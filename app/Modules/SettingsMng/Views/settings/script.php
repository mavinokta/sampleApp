<?php
/**
 * Site Settings — Alpine.js State & Core Actions (`settings/script.php`)
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php`
 * - Provides    : Reactive core state, tab/history sync, CSRF-safe landing & cache handlers, and dirty-guard helpers.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    /**
     * Alpine.js state controller for Site Settings management.
     *
     * @param {string} firstLandingKey Default landing theme key fallback
     * @returns {Object} Reactive state and action handlers
     */
    function siteSettingsPage(firstLandingKey) {
        const hostSecurityMethods = typeof window.createSettingsHostSecurityMethods === 'function'
            ? window.createSettingsHostSecurityMethods()
            : {};

        return {
            initData: {},
            activeTab: 'general',
            selectedLanding: firstLandingKey || 'login_only',
            savedLandingTheme: firstLandingKey || 'login_only',
            selectedColorTheme: 'Blue_Theme',
            savedColorTheme: 'Blue_Theme',
            defaultEngine: 'html',
            defaultLanguage: 'tr',
            supportedEngines: ['html', 'vue'],
            supportedLanguages: ['tr', 'en', 'de'],
            langFlagUriMap: {},
            landingBadges: {},
            landingLabels: {},
            allowEngineSwitch: true,
            allowLanguageSwitch: true,
            allowThemeSwitch: true,
            allowRegistration: true,
            requireEmailActivation: true,
            allowGoogleLogin: true,
            force2FA: false,
            maintenanceMode: false,
            settingsHash: '',
            securityPolicyHash: '',
            hostProfilesHash: '',
            isSubmitting: false,
            allowUnload: false,
            isDirty: false,
            secPolicyDirty: false,
            tgDirty: false,
            isSavingLanding: false,
            isClearingCache: false,
            cacheToast: '',
            cacheToastType: 'success',
            actionToast: '',
            actionToastType: 'success',
            canAction: false,
            canViewDetails: false,
            isSuperadmin: false,
            securityPolicy: {
                autoBanMinutes: 15,
                globalGetLimitPerMinute: 180,
                strikeHoneypot: 2,
                strikeHostScope: 10,
                strikeHttp403: 15,
                strikeHttp404: 30,
                sudoTtlMinutes: 15,
                auditRetentionDays: 365,
                cspMode: 'enforce'
            },
            coreSecuritySummary: {
                sessionMinutes: 120,
                unusedPatDays: 30,
                defaultPatDays: 90
            },
            isSavingSecPolicy: false,
            secPolicySuccess: '',
            secPolicyError: '',
            tgConfig: {
                enabled: false,
                botTokenConfigured: false,
                imapConfigured: false,
                imapMailbox: '',
                imapIntervalMinutes: 120,
                chatId: '',
                cooldownMinutes: 5,
                failedLoginThreshold: 3,
                loginMode: 'admin_only',
                events: {
                    ip_ban: true,
                    failed_login: true,
                    throttle_429: true,
                    host_block: true,
                    user_register: true,
                    support_mail: true
                }
            },
            tgEventGroups: [],
            integrationStatus: {
                smtpConfigured: false,
                googleConfigured: false,
                originUrl: '',
                googleAuthCallbackUrl: '',
                googleProfileCallbackUrl: ''
            },
            smtpGuideOpen: false,
            googleGuideOpen: false,
            tgGuideOpen: false,
            tgSaving: false,
            tgTesting: false,
            tgFeedback: '',
            tgFeedbackType: 'success',
            secSudoModalOpen: false,
            secSudoPassword: '',
            secSudoError: '',
            mainSudoModalOpen: false,
            mainSudoPassword: '',
            mainSudoError: '',
            secHelpOpen: false,
            activeSecHelpKey: '',
            hostProfiles: [],
            currentHost: '',
            optionalModules: [],
            isSavingHosts: false,
            hostsSuccess: '',
            hostsError: '',
            hostChipInput: '',
            hostSudoModalOpen: false,
            hostSudoPassword: '',
            hostSudoError: '',
            hostSudoPendingList: null,
            hostSudoContext: 'modal',
            hostModal: {
                open: false,
                editIdx: -1,
                error: ''
            },
            hostDraft: {
                id: '',
                label: '',
                hosts: [],
                landingTheme: '',
                colorTheme: '',
                siteTitle: '',
                allowAdmin: false,
                allModules: true,
                allowedModules: ['*']
            },
            hostDeleteModal: {
                open: false,
                idx: -1,
                label: ''
            },
            csrfHeader: 'X-CSRF-TOKEN',
            csrfHash: '',

            /**
             * Normalizes raw server host profiles for reactive table rendering.
             *
             * @param {Array<Record<string, any>>} rawProfiles Server host profile rows
             * @returns {Array<Record<string, any>>} Normalized rows
             */
            mapHostProfiles(rawProfiles) {
                return (Array.isArray(rawProfiles) ? rawProfiles : []).map((item, idx) => {
                    const mods = Array.isArray(item.allowedModules) ? [...item.allowedModules] : ['*'];
                    const hosts = Array.isArray(item.hosts) ? [...item.hosts] : [];
                    return {
                        id: item.id || ('host_' + idx),
                        label: item.label || '',
                        hosts,
                        landingTheme: item.landingTheme || '',
                        colorTheme: item.colorTheme || '',
                        siteTitle: item.siteTitle || '',
                        allowAdmin: item.allowAdmin !== false,
                        allModules: mods.includes('*'),
                        allowedModules: mods
                    };
                });
            },

            /**
             * Returns valid tab identifiers permitted for the current user's permissions.
             *
             * @returns {Array<string>} Allowed tab identifiers
             */
            getAllowedTabs() {
                const tabs = ['general', 'appearance', 'security'];
                if (this.canViewDetails) {
                    tabs.push('telegram', 'health', 'hosts', 'audit');
                }
                return tabs;
            },

            /**
             * Initializes Alpine component state, `popstate` sync, and unsaved-changes guard.
             *
             * @returns {void}
             */
            init() {
                try {
                    const p = JSON.parse(this.$el.dataset.payload || '{}');
                    this.initData = p;
                    this.selectedLanding = p.selectedLanding || firstLandingKey || 'login_only';
                    this.savedLandingTheme = this.selectedLanding;
                    this.selectedColorTheme = p.selectedColorTheme || 'Blue_Theme';
                    this.savedColorTheme = this.selectedColorTheme;
                    this.defaultEngine = p.defaultEngine || 'html';
                    this.defaultLanguage = p.defaultLanguage || 'tr';
                    this.supportedEngines = Array.isArray(p.supportedEngines) ? [...p.supportedEngines] : ['html', 'vue'];
                    this.supportedLanguages = Array.isArray(p.supportedLanguages) ? [...p.supportedLanguages] : ['tr', 'en', 'de'];
                    this.langFlagUriMap = (p.langFlagUriMap && typeof p.langFlagUriMap === 'object') ? p.langFlagUriMap : {};
                    this.landingBadges = p.landingBadges || {};
                    this.landingLabels = p.landingLabels || {};
                    this.allowEngineSwitch = Boolean(p.allowEngineSwitch);
                    this.allowLanguageSwitch = Boolean(p.allowLanguageSwitch);
                    this.allowThemeSwitch = Boolean(p.allowThemeSwitch);
                    this.allowRegistration = Boolean(p.allowRegistration);
                    this.requireEmailActivation = Boolean(p.requireEmailActivation);
                    this.allowGoogleLogin = Boolean(p.allowGoogleLogin);
                    this.force2FA = Boolean(p.force2FA);
                    this.maintenanceMode = Boolean(p.maintenanceMode);
                    this.settingsHash = String(p.settingsHash || '');
                    this.securityPolicyHash = String(p.securityPolicyHash || '');
                    this.hostProfilesHash = String(p.hostProfilesHash || '');
                    this.currentHost = p.currentHost || '';
                    this.optionalModules = Array.isArray(p.optionalModules) ? p.optionalModules : [];
                    this.isSuperadmin = Boolean(p.isSuperadmin);
                    this.canAction = Boolean(p.canAction);
                    this.canViewDetails = Boolean(p.canViewDetails);
                    const allowedTabs = this.getAllowedTabs();
                    const urlTab = new URLSearchParams(window.location.search).get('tab');
                    if (allowedTabs.includes(urlTab)) {
                        this.activeTab = urlTab;
                    }
                    if (p.securityPolicy && typeof p.securityPolicy === 'object') {
                        this.securityPolicy = { ...this.securityPolicy, ...p.securityPolicy };
                    }
                    if (p.coreSecuritySummary && typeof p.coreSecuritySummary === 'object') {
                        this.coreSecuritySummary = { ...this.coreSecuritySummary, ...p.coreSecuritySummary };
                    }
                    this.tgEventGroups = Array.isArray(p.tgEventGroups) ? p.tgEventGroups : [];
                    const dynamicEvDefaults = {};
                    this.tgEventGroups.forEach((grp) => {
                        (grp?.events || []).forEach((ev) => {
                            if (ev?.key) {
                                dynamicEvDefaults[ev.key] = true;
                            }
                        });
                    });
                    if (p.tgConfig && typeof p.tgConfig === 'object') {
                        this.tgConfig = {
                            ...this.tgConfig,
                            ...p.tgConfig,
                            events: { ...this.tgConfig.events, ...dynamicEvDefaults, ...(p.tgConfig.events || {}) }
                        };
                    } else {
                        this.tgConfig.events = { ...this.tgConfig.events, ...dynamicEvDefaults };
                    }
                    if (p.integrationStatus && typeof p.integrationStatus === 'object') {
                        this.integrationStatus = { ...this.integrationStatus, ...p.integrationStatus };
                    }
                    this.tgGuideOpen = !this.tgConfig.botTokenConfigured || !this.tgConfig.chatId;
                    this.hostProfiles = this.mapHostProfiles(p.hostProfiles);
                    this.csrfHeader = p.csrfHeader || 'X-CSRF-TOKEN';
                    const meta = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                    this.csrfHash = (meta && meta.getAttribute('content')) || p.csrfHash || '';
                    this.ensureInvariants();
                } catch (e) {
                    // Preserve static fallbacks on malformed payload
                }

                window.addEventListener('popstate', () => {
                    const urlTab = new URLSearchParams(window.location.search).get('tab');
                    this.activeTab = this.getAllowedTabs().includes(urlTab) ? urlTab : 'general';
                });

                window.addEventListener('beforeunload', (e) => {
                    if (!this.canAction || this.allowUnload || !(this.isDirty || this.secPolicyDirty || this.tgDirty)) {
                        return;
                    }
                    e.preventDefault();
                    e.returnValue = '<?= esc(lang('Settings.unsaved_changes_warn'), 'js') ?>';
                });
            },

            /**
             * Marks the form dirty when the user alters any field or switch.
             *
             * @returns {void}
             */
            markDirty() {
                if (this.canAction) {
                    this.isDirty = true;
                }
            },

            /**
             * Ensures `defaultEngine` and `defaultLanguage` are always included in supported sets.
             *
             * @returns {void}
             */
            ensureInvariants() {
                if (this.defaultEngine && !this.supportedEngines.includes(this.defaultEngine)) {
                    this.supportedEngines.unshift(this.defaultEngine);
                }
                if (this.defaultLanguage && !this.supportedLanguages.includes(this.defaultLanguage)) {
                    this.supportedLanguages.unshift(this.defaultLanguage);
                }
            },

            /**
             * Checks whether any Sudo-protected authentication toggle changed from its loaded server value.
             *
             * @returns {boolean} True when `allowRegistration`, `requireEmailActivation`, `allowGoogleLogin`, or `force2FA` changed
             */
            hasAuthSecurityFlagChanges() {
                const p = this.initData || {};
                return Boolean(this.allowRegistration) !== Boolean(p.allowRegistration)
                    || Boolean(this.requireEmailActivation) !== Boolean(p.requireEmailActivation)
                    || Boolean(this.allowGoogleLogin) !== Boolean(p.allowGoogleLogin)
                    || Boolean(this.force2FA) !== Boolean(p.force2FA);
            },

            /**
             * Handles form submission locking, prompts for Sudo password on auth toggle changes, and unblocks `beforeunload`.
             *
             * @param {SubmitEvent} event Native submit event
             * @returns {void}
             */
            handleFormSubmit(event) {
                if (this.isSubmitting) {
                    event.preventDefault();
                    return;
                }
                if (this.isSuperadmin && this.hasAuthSecurityFlagChanges() && !this.mainSudoPassword.trim()) {
                    event.preventDefault();
                    this.mainSudoError = '';
                    this.mainSudoModalOpen = true;
                    return;
                }
                this.ensureInvariants();
                this.allowUnload = true;
                this.isSubmitting = true;
            },

            /**
             * Submits the main settings POST form after collecting the Sudo Mode confirmation password.
             *
             * @returns {void}
             */
            submitMainSudo() {
                if (!this.mainSudoPassword || !this.mainSudoPassword.trim()) {
                    this.mainSudoError = <?= json_encode(lang('App.sudo.required'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                    return;
                }
                this.mainSudoError = '';
                this.mainSudoModalOpen = false;
                this.ensureInvariants();
                this.allowUnload = true;
                this.isSubmitting = true;
                this.$nextTick(() => {
                    if (this.$refs.settingsForm) {
                        this.$refs.settingsForm.submit();
                    }
                });
            },

            /**
             * Discards unsaved color/toggle/form modifications and rolls back `<html data-color-theme>`.
             *
             * @returns {void}
             */
            resetFormChanges() {
                const formEl = this.$refs.settingsForm;
                if (formEl && typeof formEl.reset === 'function') {
                    formEl.reset();
                }
                const p = this.initData || {};
                this.selectedColorTheme = this.savedColorTheme;
                document.documentElement.setAttribute('data-color-theme', this.savedColorTheme);
                this.defaultEngine = p.defaultEngine || 'html';
                this.defaultLanguage = p.defaultLanguage || 'tr';
                this.supportedEngines = Array.isArray(p.supportedEngines) ? [...p.supportedEngines] : ['html', 'vue'];
                this.supportedLanguages = Array.isArray(p.supportedLanguages) ? [...p.supportedLanguages] : ['tr', 'en', 'de'];
                this.allowEngineSwitch = Boolean(p.allowEngineSwitch);
                this.allowLanguageSwitch = Boolean(p.allowLanguageSwitch);
                this.allowThemeSwitch = Boolean(p.allowThemeSwitch);
                this.allowRegistration = Boolean(p.allowRegistration);
                this.requireEmailActivation = Boolean(p.requireEmailActivation);
                this.allowGoogleLogin = Boolean(p.allowGoogleLogin);
                this.force2FA = Boolean(p.force2FA);
                this.maintenanceMode = Boolean(p.maintenanceMode);
                this.isDirty = false;
                this.ensureInvariants();
            },

            /**
             * Returns the data URI flag icon for the currently selected default language.
             *
             * @returns {string} SVG data URI or empty string
             */
            activeDefaultLangFlagUri() {
                const code = String(this.defaultLanguage || 'tr').trim().toLowerCase();
                return this.langFlagUriMap[code] || '';
            },

            /**
             * Switches the active settings tab and updates the browser history state.
             *
             * @param {string} tab Target tab identifier
             * @returns {void}
             */
            setTab(tab) {
                if (!this.getAllowedTabs().includes(tab)) {
                    return;
                }
                this.activeTab = tab;
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab);
                window.history.pushState({ tab }, '', url.toString());
            },

            /**
             * Previews the selected TailwindAdmin color palette immediately on `<html>`.
             *
             * @param {string} themeKey Official TailwindAdmin color theme key
             * @returns {void}
             */
            previewColorTheme(themeKey) {
                if (!this.canAction || !themeKey) {
                    return;
                }
                this.selectedColorTheme = themeKey;
                this.markDirty();
                document.documentElement.setAttribute('data-color-theme', themeKey);
            },

            /**
             * Redirects immediately when an AJAX call receives HTTP 401 or a login/2FA redirect.
             *
             * @param {Response} res Fetch response instance
             * @returns {boolean} True when a redirect was triggered
             */
            redirectIfSessionExpired(res) {
                if (!res) {
                    return false;
                }
                if (res.status === 401 || (res.redirected && /\/(login|auth\/a\/)/i.test(String(res.url || '')))) {
                    this.allowUnload = true;
                    window.location.href = '<?= esc(site_url('/login'), 'js') ?>';
                    return true;
                }
                return false;
            },

            /**
             * Returns true when an HTTP 403 JSON payload is an RBAC or business denial rather than a stale CSRF error.
             *
             * @param {Object|null} d Parsed JSON payload
             * @returns {boolean} True when retry must be skipped
             */
            isPermissionOrBusiness403(d) {
                if (!d || typeof d !== 'object') {
                    return false;
                }
                if (d.error_code === 'FORBIDDEN' || d.code === 'FORBIDDEN' || d.forbidden === true) {
                    return true;
                }
                if (d.success === false || d.status === 'error') {
                    const msg = String(d.message || d.error || '');
                    return !/csrf|disallowed|securityexception/i.test(msg);
                }
                return false;
            },

            /**
             * Synchronizes rotated CSRF token headers or JSON fields into state, `<meta>`, and hidden form inputs.
             *
             * @param {Response|null} res Fetch response instance
             * @param {Object|null}   [d=null] Parsed JSON body
             * @returns {void}
             */
            syncCsrfToken(res, d = null) {
                const headerToken = res ? (res.headers.get(this.csrfHeader) || res.headers.get('X-CSRF-TOKEN') || res.headers.get('x-csrf-token')) : '';
                const nextToken = headerToken || (d && (d.csrfHash || d.csrfToken || d.hash)) || '';
                if (nextToken) {
                    this.csrfHash = nextToken;
                    if (typeof window.__syncCsrfTokenDom === 'function') {
                        window.__syncCsrfTokenDom(nextToken);
                    } else {
                        const meta = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                        if (meta) {
                            meta.setAttribute('content', nextToken);
                        }
                    }
                }
            },

            /**
             * Refreshes an expired CSRF token via `/settings/csrf`.
             *
             * @returns {Promise<boolean>} True when a new CSRF hash is retrieved
             */
            async refreshCsrfToken() {
                if (!this.initData.csrfUrl) {
                    return false;
                }
                const r = await fetch(this.initData.csrfUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                if (this.redirectIfSessionExpired(r)) {
                    return false;
                }
                const d = await r.json().catch(() => ({}));
                if (d && d.hash) {
                    this.csrfHeader = d.headerName || this.csrfHeader;
                    this.syncCsrfToken(r, d);
                    return true;
                }
                return false;
            },

            /**
             * Builds standard JSON + CSRF AJAX request headers.
             *
             * @returns {Record<string, string>} Request headers map
             */
            buildJsonHeaders() {
                const meta = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                const token = (meta && meta.getAttribute('content')) || this.csrfHash;
                return {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json',
                    [this.csrfHeader]: token
                };
            },

            /**
             * Clears system caches via AJAX POST without retrying RBAC `FORBIDDEN` denials.
             *
             * @param {boolean} [retryOn403=true] Retry once after refreshing CSRF token on 403
             * @returns {Promise<void>}
             */
            async clearSystemCache(retryOn403 = true) {
                if (!this.canAction || !this.initData.clearCacheUrl || this.isClearingCache) {
                    return;
                }
                this.isClearingCache = true;
                this.cacheToast = '';
                this.cacheToastType = 'success';
                try {
                    const res = await fetch(this.initData.clearCacheUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify({})
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        return;
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.isClearingCache = false;
                        return await this.clearSystemCache(false);
                    }
                    this.cacheToastType = (res.ok && d && d.success) ? 'success' : 'error';
                    const msg = (d && d.message) || (this.cacheToastType === 'error' ? '<?= esc(lang('Settings.conn_error'), 'js') ?>' : '');
                    if (msg) {
                        this.cacheToast = msg;
                        setTimeout(() => {
                            if (this.cacheToast === msg) {
                                this.cacheToast = '';
                            }
                        }, 4000);
                    }
                } catch (e) {
                    this.cacheToastType = 'error';
                    this.cacheToast = '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } finally {
                    this.isClearingCache = false;
                }
            },

            /**
             * Persists the selected landing page theme via AJAX POST and rolls back on failure.
             *
             * @param {string}  themeKey          Selected landing theme key
             * @param {boolean} [retryOn403=true] Retry once after refreshing CSRF token on 403
             * @returns {Promise<void>}
             */
            async saveLandingTheme(themeKey, retryOn403 = true) {
                if (!this.canAction || !themeKey || !this.initData.setLandingUrl || this.isSavingLanding) {
                    return;
                }
                const previousLanding = this.savedLandingTheme;
                this.isSavingLanding = true;
                this.actionToast = '';
                try {
                    const res = await fetch(this.initData.setLandingUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify({ theme: themeKey })
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        this.selectedLanding = previousLanding;
                        return;
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.isSavingLanding = false;
                        return await this.saveLandingTheme(themeKey, false);
                    }
                    if (res.ok && d && d.success) {
                        this.savedLandingTheme = themeKey;
                        if (typeof d.settingsHash === 'string') {
                            this.settingsHash = d.settingsHash;
                        }
                        this.actionToastType = 'success';
                        this.actionToast = d.message || '<?= esc(lang('Settings.landing_updated'), 'js') ?>';
                        setTimeout(() => {
                            this.actionToast = '';
                        }, 4000);
                    } else {
                        this.selectedLanding = previousLanding;
                        this.actionToastType = 'error';
                        this.actionToast = (d && d.message) || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                    }
                } catch (e) {
                    this.selectedLanding = previousLanding;
                    this.actionToastType = 'error';
                    this.actionToast = '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } finally {
                    this.isSavingLanding = false;
                }
            },

            ...hostSecurityMethods
        };
    }
</script>
