<?php
/**
 * Site Settings — Host Profiles & Security Shield Alpine Methods (`settings/host_security_script.php`)
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php`
 * - Provides    : Pure JS mixin methods for Multi-Host Profile management and Sudo-gated Security Shield updates.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    /**
     * Builds Host Profiles and Security Policy reactive methods mixed into `siteSettingsPage`.
     *
     * @returns {Record<string, Function>} Alpine method map
     */
    window.createSettingsHostSecurityMethods = function () {
        return {
            /**
             * Resolves human-readable landing theme label or fallback default label.
             *
             * @param {string} key Landing theme key
             * @returns {string} Display label
             */
            getLandingLabel(key) {
                if (!key) {
                    return '<?= esc(lang('Settings.hosts_inherit_default'), 'js') ?>';
                }
                return this.landingLabels[key] || key;
            },

            /**
             * Maps color theme key to its TailwindAdmin swatch utility class.
             *
             * @param {string} key Official color theme key
             * @returns {string} CSS swatch class
             */
            getColorSwatchClass(key) {
                const map = {
                    Blue_Theme: 'theme-swatch-blue',
                    Aqua_Theme: 'theme-swatch-aqua',
                    Purple_Theme: 'theme-swatch-purple',
                    Green_Theme: 'theme-swatch-green',
                    Cyan_Theme: 'theme-swatch-cyan',
                    Orange_Theme: 'theme-swatch-orange'
                };
                return map[key] || '';
            },

            /**
             * Checks whether the given hostname already belongs to a saved profile.
             *
             * @param {string} host Hostname string
             * @returns {boolean} True when covered by any configured profile
             */
            isHostCovered(host) {
                const target = String(host || '').trim().toLowerCase();
                if (!target) {
                    return false;
                }
                return this.hostProfiles.some((p) => Array.isArray(p.hosts) && p.hosts.includes(target));
            },

            /**
             * Builds unadded quick-preset subdomain suggestions derived from `currentHost`.
             *
             * @returns {Array<string>} Suggested hostnames
             */
            getQuickPresetHosts() {
                const raw = String(this.currentHost || '').trim().toLowerCase();
                if (!raw || raw === 'localhost' || /^\d+\.\d+\.\d+\.\d+$/.test(raw)) {
                    return [];
                }
                const root = raw.startsWith('www.') ? raw.slice(4) : raw;
                const candidates = [`portal.${root}`, `admin.${root}`, `www.${root}`];
                return candidates.filter((c) => !this.hostDraft.hosts.includes(c));
            },

            /**
             * Opens the Add Modal pre-filled with the active main domain and `www.` alias.
             *
             * @returns {void}
             */
            addMainDomainProfile() {
                if (!this.canAction || !this.isSuperadmin) {
                    return;
                }
                const h = String(this.currentHost || '').trim().toLowerCase();
                const isLocal = !h || h === 'localhost' || /^\d+\.\d+\.\d+\.\d+$/.test(h);
                let hosts = [h];
                if (isLocal) {
                    hosts = [h || 'localhost'];
                } else if (!h.startsWith('www.')) {
                    hosts = [h, `www.${h}`];
                }
                this.hostModal = { open: true, editIdx: -1, error: '' };
                this.hostChipInput = '';
                this.hostDraft = {
                    id: 'host_main_' + Date.now(),
                    label: h || 'Main Domain',
                    hosts,
                    landingTheme: '',
                    colorTheme: '',
                    siteTitle: '',
                    allowAdmin: true,
                    allModules: true,
                    allowedModules: ['*']
                };
            },

            /**
             * Opens the Add Modal with blank fields for a new subdomain profile.
             *
             * @returns {void}
             */
            openCreateHostModal() {
                if (!this.canAction || !this.isSuperadmin) {
                    return;
                }
                this.hostModal = { open: true, editIdx: -1, error: '' };
                this.hostChipInput = '';
                this.hostDraft = {
                    id: 'host_' + Date.now(),
                    label: '',
                    hosts: [],
                    landingTheme: '',
                    colorTheme: '',
                    siteTitle: '',
                    allowAdmin: false,
                    allModules: true,
                    allowedModules: ['*']
                };
            },

            /**
             * Opens the Edit Modal populated with the selected host profile row.
             *
             * @param {number} idx Zero-based profile index
             * @returns {void}
             */
            openEditHostModal(idx) {
                if (!this.canAction || !this.isSuperadmin) {
                    return;
                }
                const src = this.hostProfiles[idx];
                if (!src) {
                    return;
                }
                const mods = Array.isArray(src.allowedModules) ? [...src.allowedModules] : ['*'];
                this.hostModal = { open: true, editIdx: idx, error: '' };
                this.hostChipInput = '';
                this.hostDraft = {
                    id: src.id || ('host_' + idx),
                    label: src.label || '',
                    hosts: Array.isArray(src.hosts) ? [...src.hosts] : [],
                    landingTheme: src.landingTheme || '',
                    colorTheme: src.colorTheme || '',
                    siteTitle: src.siteTitle || '',
                    allowAdmin: Boolean(src.allowAdmin),
                    allModules: mods.includes('*'),
                    allowedModules: mods
                };
            },

            /**
             * Commits any text inside `hostChipInput` (comma/space separated) as domain chips.
             *
             * @returns {void}
             */
            addDraftHostChip() {
                const raw = String(this.hostChipInput || '').trim();
                if (!raw) {
                    return;
                }
                const parts = raw.split(/[\s,;]+/).map((s) => s.trim().toLowerCase()).filter(Boolean);
                parts.forEach((p) => {
                    if (!this.hostDraft.hosts.includes(p)) {
                        this.hostDraft.hosts.push(p);
                    }
                });
                this.hostChipInput = '';
            },

            /**
             * Appends a quick-preset hostname chip into `hostDraft.hosts`.
             *
             * @param {string} host Suggested hostname
             * @returns {void}
             */
            applyQuickPresetHost(host) {
                const norm = String(host || '').trim().toLowerCase();
                if (norm && !this.hostDraft.hosts.includes(norm)) {
                    this.hostDraft.hosts.push(norm);
                }
            },

            /**
             * Removes a domain chip from `hostDraft.hosts` by index.
             *
             * @param {number} chipIdx Chip array index
             * @returns {void}
             */
            removeDraftHostChip(chipIdx) {
                this.hostDraft.hosts.splice(chipIdx, 1);
            },

            /**
             * Toggles wildcard all-optional-modules access on the modal draft.
             *
             * @returns {void}
             */
            toggleDraftAllModules() {
                this.hostDraft.allModules = !this.hostDraft.allModules;
                this.hostDraft.allowedModules = this.hostDraft.allModules ? ['*'] : [];
            },

            /**
             * Toggles an optional module key inside `hostDraft.allowedModules`.
             *
             * @param {string} modKey Optional module key
             * @returns {void}
             */
            toggleDraftModule(modKey) {
                if (!Array.isArray(this.hostDraft.allowedModules)) {
                    this.hostDraft.allowedModules = [];
                }
                const pos = this.hostDraft.allowedModules.indexOf(modKey);
                if (pos >= 0) {
                    this.hostDraft.allowedModules.splice(pos, 1);
                } else {
                    this.hostDraft.allowedModules.push(modKey);
                }
            },

            /**
             * Submits the Add/Edit Modal and persists the updated profiles list immediately.
             *
             * @returns {Promise<void>}
             */
            async submitHostModal() {
                this.addDraftHostChip();
                this.hostModal.error = '';
                const entry = {
                    id: this.hostDraft.id || ('host_' + Date.now()),
                    label: String(this.hostDraft.label || '').trim() || (this.hostDraft.hosts[0] || ''),
                    hosts: [...this.hostDraft.hosts],
                    landingTheme: this.hostDraft.landingTheme || '',
                    colorTheme: this.hostDraft.colorTheme || '',
                    siteTitle: this.hostDraft.siteTitle || '',
                    allowAdmin: Boolean(this.hostDraft.allowAdmin),
                    allModules: Boolean(this.hostDraft.allModules),
                    allowedModules: this.hostDraft.allModules ? ['*'] : [...this.hostDraft.allowedModules]
                };
                const nextList = [...this.hostProfiles];
                if (this.hostModal.editIdx >= 0 && nextList[this.hostModal.editIdx]) {
                    nextList[this.hostModal.editIdx] = entry;
                } else {
                    nextList.push(entry);
                }
                const res = await this.persistHostProfilesList(nextList, '', 'modal', true);
                if (res.ok) {
                    this.hostModal.open = false;
                } else if (!res.sudoRequired) {
                    this.hostModal.error = res.message || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                }
            },

            /**
             * Opens the confirmation modal before deleting a host profile row.
             *
             * @param {number} idx Profile array index
             * @returns {void}
             */
            openDeleteHostModal(idx) {
                if (!this.canAction || !this.isSuperadmin) {
                    return;
                }
                const target = this.hostProfiles[idx];
                if (!target) {
                    return;
                }
                this.hostDeleteModal = {
                    open: true,
                    idx,
                    label: target.label || (Array.isArray(target.hosts) ? target.hosts.join(', ') : '')
                };
            },

            /**
             * Confirms and deletes the targeted host profile via AJAX POST.
             *
             * @returns {Promise<void>}
             */
            async confirmDeleteHostProfile() {
                const idx = this.hostDeleteModal.idx;
                if (idx < 0) {
                    this.hostDeleteModal.open = false;
                    return;
                }
                const nextList = this.hostProfiles.filter((_, i) => i !== idx);
                const res = await this.persistHostProfilesList(nextList, '', 'delete', true);
                if (res.ok) {
                    this.hostDeleteModal.open = false;
                } else if (!res.sudoRequired) {
                    this.hostDeleteModal.open = false;
                    this.hostsError = res.message || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                }
            },

            /**
             * Submits the Sudo password confirmation modal and retries the queued host operation.
             *
             * @returns {Promise<void>}
             */
            async submitHostSudo() {
                if (!this.hostSudoPassword || !this.hostSudoPassword.trim() || !this.hostSudoPendingList) {
                    this.hostSudoError = '<?= esc(lang('Settings.sec_policy.sudo_required'), 'js') ?>';
                    return;
                }
                const res = await this.persistHostProfilesList(
                    this.hostSudoPendingList,
                    this.hostSudoPassword,
                    this.hostSudoContext || 'modal',
                    true
                );
                if (res.ok) {
                    if (this.hostSudoContext === 'modal') {
                        this.hostModal.open = false;
                    } else {
                        this.hostDeleteModal.open = false;
                    }
                } else if (!res.sudoRequired) {
                    this.hostSudoModalOpen = false;
                    if (this.hostSudoContext === 'modal') {
                        this.hostModal.error = res.message || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                    } else {
                        this.hostsError = res.message || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                    }
                }
            },

            /**
             * Persists a candidate host profile array to `/settings/host-profiles` with Sudo & 409 lock handling.
             *
             * @param {Array<Record<string, any>>} candidateList   Candidate profiles array
             * @param {string}                    [inlinePwd='']    Optional Sudo confirmation password
             * @param {string}                    [context='modal'] Origin UI context (`modal` | `delete`)
             * @param {boolean}                   [retryOn403=true] Retry once on stale CSRF (skipped on FORBIDDEN)
             * @returns {Promise<{ok: boolean, sudoRequired?: boolean, message: string}>}
             */
            async persistHostProfilesList(candidateList, inlinePwd = '', context = 'modal', retryOn403 = true) {
                if (!this.canAction || !this.isSuperadmin || !this.initData.saveHostProfilesUrl || this.isSavingHosts) {
                    return { ok: false, message: '<?= esc(lang('Settings.conn_error'), 'js') ?>' };
                }
                this.isSavingHosts = true;
                this.hostsSuccess = '';
                this.hostsError = '';
                this.hostSudoError = '';
                const payloadProfiles = candidateList.map((p) => ({
                    id: p.id,
                    label: p.label || '',
                    hosts: Array.isArray(p.hosts) ? p.hosts : [],
                    landingTheme: p.landingTheme || '',
                    colorTheme: p.colorTheme || '',
                    siteTitle: p.siteTitle || '',
                    allowAdmin: Boolean(p.allowAdmin),
                    allowedModules: p.allModules ? ['*'] : (Array.isArray(p.allowedModules) ? p.allowedModules : [])
                }));
                const bodyPayload = {
                    profiles: payloadProfiles,
                    expected_host_hash: this.hostProfilesHash || ''
                };
                if (inlinePwd) {
                    bodyPayload.sudo_password = inlinePwd;
                }
                try {
                    const res = await fetch(this.initData.saveHostProfilesUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify(bodyPayload)
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        return { ok: false, message: '<?= esc(lang('Settings.conn_error'), 'js') ?>' };
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.isSavingHosts = false;
                        return await this.persistHostProfilesList(candidateList, inlinePwd, context, false);
                    }
                    if (res.status === 428 || (d && d.sudoRequired)) {
                        this.hostSudoPendingList = candidateList;
                        this.hostSudoContext = context;
                        if (context === 'delete') {
                            this.hostDeleteModal.open = false;
                        }
                        if (this.hostSudoModalOpen) {
                            this.hostSudoError = (d && d.message) || '<?= esc(lang('Settings.sec_policy.sudo_required'), 'js') ?>';
                        } else {
                            this.hostSudoPassword = '';
                            this.hostSudoModalOpen = true;
                        }
                        return { ok: false, sudoRequired: true, message: (d && d.message) || '' };
                    }
                    if (res.status === 409 && d && Array.isArray(d.hostProfiles)) {
                        this.hostProfiles = this.mapHostProfiles(d.hostProfiles);
                        if (typeof d.hostProfilesHash === 'string') {
                            this.hostProfilesHash = d.hostProfilesHash;
                        }
                    }
                    if (d && d.success) {
                        this.hostSudoModalOpen = false;
                        this.hostSudoPassword = '';
                        this.hostSudoPendingList = null;
                        this.hostsSuccess = d.message || '';
                        this.hostProfiles = this.mapHostProfiles(d.hostProfiles);
                        if (typeof d.hostProfilesHash === 'string') {
                            this.hostProfilesHash = d.hostProfilesHash;
                        }
                        setTimeout(() => {
                            this.hostsSuccess = '';
                        }, 4000);
                        return { ok: true, message: this.hostsSuccess };
                    }
                    return { ok: false, message: (d && d.message) || '<?= esc(lang('Settings.conn_error'), 'js') ?>' };
                } catch (e) {
                    return { ok: false, message: '<?= esc(lang('Settings.conn_error'), 'js') ?>' };
                } finally {
                    this.isSavingHosts = false;
                }
            },

            /**
             * Saves operational Security Shield policies via Sudo-protected AJAX POST.
             *
             * @param {string}  [inlinePwd='']    Optional Sudo confirmation password
             * @param {boolean} [retryOn403=true] Retry once on stale CSRF (skipped on FORBIDDEN)
             * @returns {Promise<void>}
             */
            async saveSecurityPolicy(inlinePwd = '', retryOn403 = true) {
                if (!this.canAction || !this.isSuperadmin || !this.initData.saveSecurityPolicyUrl || this.isSavingSecPolicy) {
                    return;
                }
                this.isSavingSecPolicy = true;
                this.secPolicySuccess = '';
                this.secPolicyError = '';
                this.secSudoError = '';
                const payload = {
                    ...this.securityPolicy,
                    expected_policy_hash: this.securityPolicyHash || ''
                };
                if (inlinePwd) {
                    payload.sudo_password = inlinePwd;
                }
                try {
                    const res = await fetch(this.initData.saveSecurityPolicyUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify(payload)
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        return;
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.isSavingSecPolicy = false;
                        return await this.saveSecurityPolicy(inlinePwd, false);
                    }
                    if (res.status === 409 && d && d.securityPolicy) {
                        this.securityPolicy = { ...this.securityPolicy, ...d.securityPolicy };
                        if (typeof d.securityPolicyHash === 'string') {
                            this.securityPolicyHash = d.securityPolicyHash;
                        }
                        this.secPolicyDirty = false;
                        this.secPolicyError = d.message || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                        return;
                    }
                    if (res.status === 428 || (d && d.sudoRequired)) {
                        if (this.secSudoModalOpen) {
                            this.secSudoError = (d && d.message) || '';
                        } else {
                            this.secSudoPassword = '';
                            this.secSudoModalOpen = true;
                        }
                        return;
                    }
                    if (d && d.success) {
                        this.secSudoModalOpen = false;
                        this.secSudoPassword = '';
                        this.secPolicyDirty = false;
                        if (d.securityPolicy) {
                            this.securityPolicy = { ...this.securityPolicy, ...d.securityPolicy };
                        }
                        if (typeof d.securityPolicyHash === 'string') {
                            this.securityPolicyHash = d.securityPolicyHash;
                        }
                        this.secPolicySuccess = d.message || '';
                    } else {
                        this.secPolicyError = (d && d.message) || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                    }
                } catch (e) {
                    this.secPolicyError = '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } finally {
                    this.isSavingSecPolicy = false;
                }
            },

            /**
             * Opens the security policy reference guide and scrolls to the clicked field explanation.
             *
             * @param {string} key Security field explanation key
             * @returns {void}
             */
            focusSecPolicyHelp(key) {
                this.secHelpOpen = true;
                this.activeSecHelpKey = key;
                this.$nextTick(() => {
                    const el = document.getElementById('sec-help-' + key);
                    if (el) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                });
            },

            /**
             * Submits Sudo password modal and retries persisting Security Shield policies.
             *
             * @returns {Promise<void>}
             */
            async submitSecuritySudo() {
                if (!this.secSudoPassword || !this.secSudoPassword.trim()) {
                    return;
                }
                await this.saveSecurityPolicy(this.secSudoPassword);
            },

            /**
             * Persists Telegram alert switches, Chat ID, thresholds, and IMAP interval via AJAX POST.
             *
             * @param {boolean} [retryOn403=true] Automatically refresh expired CSRF token once on 403
             * @returns {Promise<void>}
             */
            async saveTelegramConfig(retryOn403 = true) {
                if (!this.canAction || this.tgSaving || !this.initData?.saveTelegramUrl) {
                    return;
                }
                this.tgSaving = true;
                this.tgFeedback = '';
                try {
                    const res = await fetch(this.initData.saveTelegramUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify({
                            enabled: Boolean(this.tgConfig.enabled),
                            chat_id: String(this.tgConfig.chatId || ''),
                            cooldown_minutes: Number(this.tgConfig.cooldownMinutes || 5),
                            failed_login_threshold: Number(this.tgConfig.failedLoginThreshold || 3),
                            login_mode: String(this.tgConfig.loginMode || 'admin_only'),
                            imap_interval_minutes: Number(this.tgConfig.imapIntervalMinutes || 120),
                            events: this.tgConfig.events || {}
                        })
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        return;
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.tgSaving = false;
                        return await this.saveTelegramConfig(false);
                    }
                    if (d && d.success) {
                        this.tgDirty = false;
                        if (d.tgConfig) {
                            this.tgConfig = {
                                ...this.tgConfig,
                                ...d.tgConfig,
                                events: { ...(this.tgConfig.events || {}), ...(d.tgConfig.events || {}) }
                            };
                        }
                        this.tgFeedbackType = 'success';
                        this.tgFeedback = d.message || '';
                    } else {
                        this.tgFeedbackType = 'error';
                        this.tgFeedback = (d && d.message) || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                    }
                } catch (e) {
                    this.tgFeedbackType = 'error';
                    this.tgFeedback = '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } finally {
                    this.tgSaving = false;
                }
            },

            /**
             * Dispatches a live Telegram test alert to the typed or stored Chat ID via AJAX POST.
             *
             * @param {boolean} [retryOn403=true] Automatically refresh expired CSRF token once on 403
             * @returns {Promise<void>}
             */
            async sendTelegramTest(retryOn403 = true) {
                if (!this.canAction || this.tgTesting || !this.initData?.testTelegramUrl) {
                    return;
                }
                this.tgTesting = true;
                this.tgFeedback = '';
                try {
                    const res = await fetch(this.initData.testTelegramUrl, {
                        method: 'POST',
                        headers: this.buildJsonHeaders(),
                        body: JSON.stringify({ chat_id: String(this.tgConfig.chatId || '') })
                    });
                    if (this.redirectIfSessionExpired(res)) {
                        return;
                    }
                    this.syncCsrfToken(res);
                    const d = await res.json().catch(() => ({}));
                    this.syncCsrfToken(null, d);
                    if (res.status === 403 && retryOn403 && !this.isPermissionOrBusiness403(d) && await this.refreshCsrfToken()) {
                        this.tgTesting = false;
                        return await this.sendTelegramTest(false);
                    }
                    this.tgFeedbackType = d && d.success ? 'success' : 'error';
                    this.tgFeedback = (d && d.message) || '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } catch (e) {
                    this.tgFeedbackType = 'error';
                    this.tgFeedback = '<?= esc(lang('Settings.conn_error'), 'js') ?>';
                } finally {
                    this.tgTesting = false;
                }
            }
        };
    };
</script>
