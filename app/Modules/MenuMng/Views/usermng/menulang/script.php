<?php
/**
 * MenuLangMng — Alpine.js State Script (`usermng/menulang/script.php`)
 * - Included By : `app/Modules/MenuMng/Views/usermng/menulang/index.php`
 * - Provides    : Alpine.js reactive state, dirty snapshot tracking, and hardened `requestJson()`.
 *
 * @var \CodeIgniter\View\View           $this
 * @var bool|null                        $canAction
 * @var string|null                      $activeLocale
 * @var string|null                      $defaultLanguage
 * @var string|null                      $snapshotHash
 * @var list<array<string, mixed>>|null  $menuTree
 * @var list<array<string, mixed>>|null  $allLanguages
 */
$jsonFlags     = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$alpinePayload = [
    'canAction'       => ! empty($canAction),
    'activeLocale'    => $activeLocale ?? 'tr',
    'defaultLanguage' => strtolower(trim((string) ($defaultLanguage ?? 'tr'))),
    'snapshotHash'    => (string) ($snapshotHash ?? ''),
    'menuTree'        => $menuTree ?? [],
    'allLanguages'    => $allLanguages ?? [],
    'csrfName'        => csrf_token(),
    'csrfHash'        => csrf_hash(),
    'csrfHeader'      => config('Security')->headerName ?? 'X-CSRF-TOKEN',
    'urls'            => [
        'csrf'          => site_url('/menumng/csrf'),
        'save'          => site_url('/menulangmng/save'),
        'saveLanguages' => site_url('/menulangmng/save-languages'),
        'login'         => site_url('/login'),
    ],
    'labels' => [
        'allItems'       => lang('MenuMng.langmng_all_items_group'),
        'langOptions'    => lang('MenuMng.langmng_lang_options_group'),
        'mainHeader'     => lang('MenuMng.level_main_header'),
        'savedSuccess'   => lang('MenuMng.langmng_saved_success'),
        'langsSaved'     => lang('MenuMng.langmng_langs_saved_success'),
        'saveError'      => lang('MenuMng.save_error'),
        'connError'      => lang('MenuMng.server_conn_error'),
        'toastSuccess'   => lang('MenuMng.toast_success_title'),
        'defaultLocked'  => lang('MenuMng.langmng_default_lang_locked', [strtoupper((string) ($defaultLanguage ?? 'tr'))]),
    ],
];
?>
<script>
    window.__MENULANG_PAYLOAD__ = <?= json_encode($alpinePayload, $jsonFlags) ?>;

    /**
     * Initializes the Alpine.js reactive state for menu language and translation management.
     *
     * @returns {Record<string, any>} Alpine component state object
     */
    function menuLangMngState() {
        const P = window.__MENULANG_PAYLOAD__ || {};
        const L = P.labels || {};
        const normalizeLangRows = (rawList) => (Array.isArray(rawList) ? rawList : []).map((l) => ({
            ...l,
            code: String((l && l.code) || '').trim().toLowerCase(),
            name: l && l.name && typeof l.name === 'object' ? { tr: l.name.tr || '', en: l.name.en || '' } : { tr: '', en: '' }
        }));
        const buildSnapshot = (tree, langs) => JSON.stringify({ menuTree: tree || [], allLanguages: langs || [] });
        const initialTree = P.menuTree || [];
        const initialLangs = normalizeLangRows(P.allLanguages || []);

        return {
            canAction: Boolean(P.canAction),
            activeLocale: P.activeLocale || 'tr',
            defaultLanguage: String(P.defaultLanguage || 'tr').toLowerCase(),
            snapshotHash: String(P.snapshotHash || ''),
            menuTree: initialTree,
            allLanguages: initialLangs,
            savedSnapshot: buildSnapshot(initialTree, initialLangs),
            activeGroupKey: 'all',
            groupSearch: '',
            isSubmitting: false,
            feedbackMsg: '',
            feedbackType: 'success',
            toasts: [],
            toastCounter: 0,
            csrfName: P.csrfName || 'csrf_test_name',
            csrfHash: P.csrfHash || '',
            csrfHeader: P.csrfHeader || 'X-CSRF-TOKEN',
            urls: P.urls || {},

            /** Checks whether unsaved changes exist relative to last persisted snapshot. @returns {boolean} */
            get isDirty() {
                return this.canAction && buildSnapshot(this.menuTree, this.allLanguages) !== this.savedSnapshot;
            },
            /** Returns active configured UI languages. @returns {Array<Record<string, any>>} */
            get activeLanguages() {
                return (this.allLanguages || []).filter((l) => Number(l.status) === 1 && l.code);
            },
            /** Builds sidebar filter groups including `all`, `languageOptions`, and root headers. @returns {Array<Record<string, any>>} */
            get sidebarGroups() {
                let total = 0;
                (this.menuTree || []).forEach((g) => {
                    total += 1 + (Array.isArray(g.items) ? g.items.length : 0);
                });
                const list = [
                    { key: 'all', title: L.allItems || 'All', subtitle: 'shield_menu_items', icon: 'pi pi-list', count: total },
                    { key: 'languageOptions', title: L.langOptions || 'Languages', subtitle: 'MenuMng.languages', icon: 'pi pi-globe', count: (this.allLanguages || []).length }
                ];
                (this.menuTree || []).forEach((g) => {
                    if (g.header) {
                        const h = g.header;
                        const displayTitle = (h.title_lang && (h.title_lang[this.activeLocale] || h.title_lang.tr || h.title_lang.en)) || h.title;
                        list.push({
                            key: `group_${h.id}`,
                            title: displayTitle,
                            subtitle: h.route_path || `${L.mainHeader || 'Header'} #${h.id}`,
                            icon: 'pi pi-folder',
                            count: 1 + (Array.isArray(g.items) ? g.items.length : 0)
                        });
                    }
                });
                return list;
            },
            /** Filters sidebar groups by search text. @returns {Array<Record<string, any>>} */
            get filteredGroups() {
                const q = this.groupSearch.trim().toLocaleLowerCase('tr');
                if (!q) {
                    return this.sidebarGroups;
                }
                return this.sidebarGroups.filter((g) =>
                    g.title.toLocaleLowerCase('tr').includes(q) || g.subtitle.toLocaleLowerCase('tr').includes(q)
                );
            },
            /** Returns metadata summary for currently active group. @returns {Record<string, any>} */
            get activeGroupMeta() {
                return this.sidebarGroups.find((g) => g.key === this.activeGroupKey)
                    || this.sidebarGroups[0]
                    || { title: '', subtitle: '', count: 0 };
            },
            /** Returns flattened list of menu items under active group filter. @returns {Array<Record<string, any>>} */
            get displayedItems() {
                const rows = [];
                (this.menuTree || []).forEach((g) => {
                    if (!g.header) {
                        return;
                    }
                    if (this.activeGroupKey === 'all' || this.activeGroupKey === `group_${g.header.id}`) {
                        if (!g.header.title_lang) {
                            g.header.title_lang = { tr: g.header.title || '' };
                        }
                        rows.push(g.header);
                        (g.items || []).forEach((sub) => {
                            if (!sub.title_lang) {
                                sub.title_lang = { tr: sub.title || '' };
                            }
                            rows.push(sub);
                        });
                    }
                });
                return rows;
            },
            /** Registers browser `beforeunload` warning for unsaved edits. @returns {void} */
            init() {
                window.addEventListener('beforeunload', (event) => {
                    if (this.isDirty) {
                        event.preventDefault();
                        event.returnValue = '';
                    }
                });
            },
            /** Checks whether a language row matches locked `Site.defaultLanguage`. @param {Record<string, any>} row @returns {boolean} */
            isDefaultLanguageRow(row) {
                const code = String((row && row.code) || '').trim().toLowerCase();
                return code !== '' && code === this.defaultLanguage;
            },
            /** Returns localized default-language lock tooltip text. @returns {string} */
            defaultLangLockedMsg() {
                return L.defaultLocked || '';
            },
            /** Switches active sidebar group. @param {string} key @returns {void} */
            selectGroup(key) {
                this.activeGroupKey = key;
                this.feedbackMsg = '';
            },
            /** Syncs Turkish title updates back into item `title`. @param {Record<string, any>} item @param {string} code @returns {void} */
            onItemLangInput(item, code) {
                if (!this.canAction) {
                    return;
                }
                if (code === 'tr' && item.title_lang && item.title_lang.tr) {
                    item.title = item.title_lang.tr;
                }
            },
            /** Appends an empty language configuration row. @returns {void} */
            addLanguageRow() {
                if (!this.canAction) {
                    return;
                }
                this.allLanguages.push({
                    code: '',
                    name: { tr: '', en: '' },
                    order: this.allLanguages.length + 1,
                    status: 1
                });
            },
            /** Toggles language active state when not locked as default site language. @param {Record<string, any>} lRow @returns {void} */
            toggleLanguageStatus(lRow) {
                if (!this.canAction || this.isDefaultLanguageRow(lRow)) {
                    return;
                }
                lRow.status = Number(lRow.status) === 1 ? 0 : 1;
            },
            /** Toggles menu item active state inline. @param {Record<string, any>} item @returns {void} */
            toggleItemStatus(item) {
                if (!this.canAction) {
                    return;
                }
                item.is_active = Number(item.is_active) === 1 ? 0 : 1;
            },
            /** Removes a language row when editable and not locked. @param {number} idx @returns {void} */
            removeLanguageRow(idx) {
                const target = this.allLanguages[idx];
                if (!this.canAction || this.allLanguages.length <= 1 || this.isDefaultLanguageRow(target)) {
                    return;
                }
                this.allLanguages.splice(idx, 1);
            },
            /** Restores state back to the last persisted snapshot. @returns {void} */
            resetChanges() {
                try {
                    const parsed = JSON.parse(this.savedSnapshot);
                    if (Array.isArray(parsed.menuTree)) {
                        this.menuTree = parsed.menuTree;
                    }
                    if (Array.isArray(parsed.allLanguages)) {
                        this.allLanguages = parsed.allLanguages;
                    }
                    this.feedbackMsg = '';
                } catch {
                    this.feedbackMsg = '';
                }
            },
            /** Adds a 4-second auto-dismissing toast notification. @param {'success'|'error'|'info'} type @param {string} title @param {string} message @returns {void} */
            addToast(type, title, message) {
                const id = ++this.toastCounter;
                this.toasts.push({ id, type, title, message });
                setTimeout(() => this.removeToast(id), 4000);
            },
            /** Removes a toast by ID. @param {number} id @returns {void} */
            removeToast(id) {
                this.toasts = this.toasts.filter((item) => item.id !== id);
            },
            /** Synchronizes CSRF token into component state, `<meta>`, and DOM inputs. @param {Record<string, any>} data @returns {void} */
            syncCsrf(data) {
                if (!data || typeof data !== 'object') {
                    return;
                }
                if (data.csrfName) {
                    this.csrfName = data.csrfName;
                }
                const nextHash = data.csrfHash || data.hash || '';
                if (nextHash) {
                    this.csrfHash = String(nextHash);
                    const metaEl = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                    if (metaEl) {
                        metaEl.setAttribute('content', this.csrfHash);
                    }
                    if (typeof window.__syncCsrfTokenDom === 'function') {
                        window.__syncCsrfTokenDom(this.csrfHash);
                    }
                }
            },
            /** Executes CSRF-aware AJAX JSON request without retrying RBAC `403` errors. @param {string} url @param {Record<string, any>} payload @param {boolean} [retryOnCsrf=true] @returns {Promise<Record<string, any>>} */
            async requestJson(url, payload, retryOnCsrf = true) {
                const metaEl = document.querySelector(`meta[name="${this.csrfHeader}"]`);
                const hash = this.csrfHash || (metaEl ? metaEl.getAttribute('content') : '') || '';
                const bodyObj = { ...(payload || {}) };
                if (this.csrfName && hash) {
                    bodyObj[this.csrfName] = hash;
                }
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        [this.csrfHeader]: hash
                    },
                    body: JSON.stringify(bodyObj)
                });
                if (res.redirected && /\/(login|auth\/a\/)/.test(res.url || '')) {
                    window.location.assign(res.url);
                    return { success: false, redirected: true };
                }
                const data = await res.json().catch(() => ({}));
                if (res.status === 401) {
                    window.location.assign((data && data.redirect) || this.urls.login || '/login');
                    return { success: false, redirected: true };
                }
                if (res.status === 403 && retryOnCsrf && data.error_code !== 'FORBIDDEN' && data.code !== 'permission_denied' && !data.csrfHash && this.urls.csrf) {
                    const csrfRes = await fetch(this.urls.csrf, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const csrfData = await csrfRes.json().catch(() => ({}));
                    this.syncCsrf(csrfData);
                    return this.requestJson(url, payload, false);
                }
                const headerHash = res.headers && (res.headers.get(this.csrfHeader) || res.headers.get('x-csrf-token'));
                if (headerHash) {
                    this.syncCsrf({ csrfHash: headerHash });
                }
                this.syncCsrf(data);
                return data;
            },
            /** Persists language configuration or bulk menu translations via AJAX POST. @returns {Promise<void>} */
            async saveAll() {
                if (!this.canAction || this.isSubmitting) {
                    return;
                }
                this.isSubmitting = true;
                this.feedbackMsg = '';
                const isLangOpt = this.activeGroupKey === 'languageOptions';
                const url = isLangOpt ? this.urls.saveLanguages : this.urls.save;
                const payload = isLangOpt
                    ? { languages: this.allLanguages }
                    : { group_key: this.activeGroupKey, expected_snapshot_hash: this.snapshotHash, items: this.displayedItems };
                try {
                    const data = await this.requestJson(url, payload);
                    if (data.redirected) {
                        return;
                    }
                    if (data.success) {
                        if (Array.isArray(data.menuTree)) {
                            this.menuTree = data.menuTree;
                        }
                        if (Array.isArray(data.allLanguages)) {
                            this.allLanguages = normalizeLangRows(data.allLanguages);
                        }
                        if (data.snapshotHash) {
                            this.snapshotHash = String(data.snapshotHash);
                        }
                        this.savedSnapshot = buildSnapshot(this.menuTree, this.allLanguages);
                        const msg = data.message || (isLangOpt ? L.langsSaved : L.savedSuccess);
                        this.addToast('success', L.toastSuccess || 'Success', msg);
                        if (isLangOpt) {
                            window.dispatchEvent(new CustomEvent('menu-languages-updated', { detail: this.allLanguages }));
                        }
                        window.dispatchEvent(new CustomEvent('menu-tree-updated'));
                    } else {
                        this.feedbackType = 'error';
                        this.feedbackMsg = data.message || L.saveError;
                    }
                } catch {
                    this.feedbackType = 'error';
                    this.feedbackMsg = L.connError;
                } finally {
                    this.isSubmitting = false;
                }
            }
        };
    }
</script>
