<?php
/**
 * ============================================================================
 * ModuleMng — Shared Browser Globals, CSRF Client & Badge Helpers (`modulemng/helpers_script.php`)
 * ============================================================================
 * Included By: `Modules\ModuleMng\Views\modulemng\index`
 *
 * Bootstraps initial SSR state globals, provides CSRF synchronization, subdirectory-safe
 * `401`/2FA redirect detection, `FORBIDDEN` 403 guards, `428` Sudo event dispatch, and
 * reactive scope-badge builders so `modulemng/script.php` stays concise and modular.
 *
 * @var \CodeIgniter\View\View           $this
 * @var array<int|string, mixed>|null    $installedModules
 * @var array<int, array<string, mixed>> $moduleSettingsTabs
 * @var list<array<string, mixed>>|null  $auditHistory
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperadmin
 */
$jsonFlags        = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$tabKeys          = array_values(array_filter(array_map(static fn ($t): string => (string) ($t['key'] ?? ''), $moduleSettingsTabs ?? [])));
$initialHashes    = [];
$initialTabValues = [];
foreach (($moduleSettingsTabs ?? []) as $tRow) {
    $tk = (string) ($tRow['key'] ?? '');
    if ($tk === '') {
        continue;
    }
    if (! empty($tRow['valuesHash'])) {
        $initialHashes[$tk] = (string) $tRow['valuesHash'];
    }
    $fieldMap = [];
    foreach ((array) ($tRow['fields'] ?? []) as $tf) {
        $fn = (string) ($tf['name'] ?? ($tf['key'] ?? ''));
        if ($fn !== '') {
            $fType         = (string) ($tf['type'] ?? 'text');
            $fieldMap[$fn] = ($fType === 'boolean' || $fType === 'switch') ? ! empty($tf['value']) : (string) ($tf['value'] ?? '');
        }
    }
    $initialTabValues[$tk] = $fieldMap;
}
$appBasePath = rtrim((string) (parse_url(site_url('/'), PHP_URL_PATH) ?? ''), '/');
$badgeLabels = [
    'landing'     => lang('ModuleMng.col_landing'),
    'pageUnit'    => lang('ModuleMng.page_unit'),
    'menuUnit'    => lang('ModuleMng.menu_unit'),
    'permUnit'    => lang('ModuleMng.perm_unit'),
    'requires'    => lang('ModuleMng.requires_label'),
    'requiredBy'  => lang('ModuleMng.required_by_label'),
];
?>
<script <?= csp_script_nonce() ?>>
    window.__modulemngAllModules = <?= json_encode(array_values($installedModules ?? []), $jsonFlags) ?>;
    window.__modulemngAuditHistory = <?= json_encode(array_values($auditHistory ?? []), $jsonFlags) ?>;
    window.__modulemngTabKeys = <?= json_encode($tabKeys, $jsonFlags) ?>;
    window.__modulemngTabHashes = <?= json_encode($initialHashes, $jsonFlags) ?>;
    window.__modulemngTabValues = <?= json_encode($initialTabValues, $jsonFlags) ?>;
    window.__modulemngCanAction = <?= ! empty($canAction) ? 'true' : 'false' ?>;
    window.__modulemngCanViewDetails = <?= ! empty($canViewDetails) ? 'true' : 'false' ?>;
    window.__modulemngIsSuperadmin = <?= ! empty($isSuperadmin) ? 'true' : 'false' ?>;
    window.modulemngCsrfName = <?= json_encode(csrf_token(), $jsonFlags) ?>;
    window.modulemngCsrfHeader = <?= json_encode(csrf_header(), $jsonFlags) ?>;
    window.modulemngCsrfHash = <?= json_encode(csrf_hash(), $jsonFlags) ?>;
    window.modulemngBasePath = <?= json_encode($appBasePath, $jsonFlags) ?>;
    window.__modulemngBadgeLabels = <?= json_encode($badgeLabels, $jsonFlags) ?>;

    /**
     * Normalize `moduleSettingsTabs` array into `{ tabKey: { fieldName: value } }` map.
     *
     * @param {Array<Object>} tabs Server `moduleSettingsTabs` list
     * @returns {Object} Field value map keyed by tab key
     */
    window.modulemngExtractTabValues = function(tabs) {
        const out = {};
        if (!Array.isArray(tabs)) {
            return out;
        }
        tabs.forEach(function(tRow) {
            if (!tRow || !tRow.key) {
                return;
            }
            const fMap = {};
            (Array.isArray(tRow.fields) ? tRow.fields : []).forEach(function(f) {
                const fn = f.name || f.key || '';
                if (!fn) {
                    return;
                }
                const fType = String(f.type || 'text');
                fMap[fn] = (fType === 'boolean' || fType === 'switch') ? Boolean(f.value) : String(f.value ?? '');
            });
            out[tRow.key] = fMap;
        });
        return out;
    };

    /**
     * Build a stable JSON snapshot of editable identity fields to detect unsaved changes.
     *
     * @param {Object} m Reactive `editModal` state object
     * @returns {string} Serialized identity fields snapshot
     */
    window.modulemngEditSnapshot = function(m) {
        return JSON.stringify([
            String(m.title || ''),
            String(m.description || ''),
            String(m.icon || ''),
            String(m.color || ''),
            String(m.siteTitle || ''),
            String(m.siteSlogan || '')
        ]);
    };

    /**
     * Build reactive Scope & Integration Summary badges matching Vue `buildModuleScopeBadges`.
     *
     * @param {Object} mod Module descriptor object
     * @returns {Array<{ key: string, icon: string, text: string, cls: string }>} Badge list
     */
    window.modulemngBuildScopeBadges = function(mod) {
        const caps = (mod && mod.capabilities) ? mod.capabilities : {};
        const feats = (mod && mod.features) ? mod.features : {};
        const lbl = window.__modulemngBadgeLabels || {};
        const landingActive = feats.landingActive !== false;
        const addTabCount = (caps.hasDashboardTab ? 1 : 0)
            + (caps.hasProfileTab ? 1 : 0)
            + (caps.hasUsermngTab ? 1 : 0)
            + (caps.hasUsermenuTab ? 1 : 0)
            + (caps.hasSettingsTab ? 1 : 0);
        const badges = [];
        if (caps.hasLanding) {
            badges.push({
                key: 'landing',
                icon: 'pi pi-desktop',
                text: lbl.landing || 'Landing',
                cls: landingActive ? 'bg-lightsecondary text-secondary border-secondary/30' : 'bg-lightgray text-muted border-ld dark:bg-darkgray'
            });
        }
        if (caps.hasUserPages) {
            badges.push({ key: 'pages', icon: 'pi pi-compass', text: Number(caps.userPageCount || 0) + ' ' + (lbl.pageUnit || 'Pages'), cls: 'bg-lightprimary text-primary border-primary/20' });
        }
        if (addTabCount > 0) {
            badges.push({ key: 'addtab', icon: 'pi pi-clone', text: addTabCount + ' AddTab', cls: 'bg-lightsecondary text-secondary border-secondary/30' });
        }
        if (caps.hasMenu) {
            badges.push({ key: 'menu', icon: 'pi pi-list', text: Number(caps.menuCount || 0) + ' ' + (lbl.menuUnit || 'Menus'), cls: 'bg-lightinfo dark:bg-darkinfo text-info border-info/30' });
        }
        if (caps.hasPermissions) {
            badges.push({ key: 'perms', icon: 'pi pi-shield', text: Number(caps.permissionCount || 0) + ' ' + (lbl.permUnit || 'Perms'), cls: 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' });
        }
        const depCfg = [
            { k: 'requires', icon: 'pi pi-link', label: lbl.requires || 'Requires', cls: 'bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border-warning/30' },
            { k: 'requiredBy', icon: 'pi pi-share-alt', label: lbl.requiredBy || 'Required By', cls: 'bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border-error/30' }
        ];
        depCfg.forEach(function(dc) {
            if (!Array.isArray(caps[dc.k]) || caps[dc.k].length === 0) {
                return;
            }
            const names = caps[dc.k].map(function(item) {
                return (item && typeof item === 'object') ? String(item.title || item.name || item.key || '').trim() : String(item || '').trim();
            }).filter(Boolean);
            if (names.length > 0) {
                badges.push({ key: dc.k, icon: dc.icon, text: dc.label + ': ' + names.join(', '), cls: dc.cls });
            }
        });
        return badges;
    };

    /**
     * Resolves role group badge utility classes for ModuleMng modals and matrix rows.
     *
     * @param {string}  groupName Role group identifier
     * @param {boolean} [isMatrix=false] True when rendered inside the preset matrix card
     * @returns {string} TailwindAdmin badge utility class list
     */
    window.modulemngRoleBadgeCls = function(groupName, isMatrix) {
        if (groupName === 'superadmin') {
            return 'bg-lightsecondary text-secondary border-secondary/30';
        }
        if (groupName === 'admin') {
            return 'bg-lightprimary text-primary border-primary/20';
        }
        if (isMatrix) {
            return 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30';
        }
        return 'bg-lightgray dark:bg-darkgray text-ld border-ld';
    };

    /**
     * Synchronize CSRF token name and hash from JSON payloads or HTTP response headers.
     *
     * @param {Object|null} data Response payload containing optional `csrfName`/`csrfHash`
     * @param {string} [headerHash=''] Rotated CSRF HTTP header value
     * @returns {void}
     */
    window.syncModuleMngCsrf = function(data, headerHash = '') {
        if (data && typeof data === 'object' && data.csrfName) {
            window.modulemngCsrfName = data.csrfName;
        }
        const nextHash = headerHash || (data && typeof data === 'object' ? (data.csrfHash || data.csrfToken || data.hash) : '') || '';
        if (nextHash) {
            window.modulemngCsrfHash = nextHash;
            if (typeof window.__syncCsrfTokenDom === 'function') {
                window.__syncCsrfTokenDom(nextHash);
            } else {
                const hdrName = window.modulemngCsrfHeader || 'X-CSRF-TOKEN';
                const metaEl = document.querySelector('meta[name="' + hdrName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
                if (metaEl) {
                    metaEl.setAttribute('content', nextHash);
                }
            }
            document.querySelectorAll('input[name="' + window.modulemngCsrfName + '"]').forEach(function(inp) {
                inp.value = nextHash;
            });
        }
    };

    /**
     * Redirect browser when an AJAX fetch receives an expired-session or Shield 2FA HTML response.
     *
     * @param {Response} res Fetch API Response object
     * @returns {boolean} True when response is an auth redirect/HTML login page
     */
    window.modulemngHandleAuthResponse = function(res) {
        if (!res) {
            return false;
        }
        if (res.status === 401) {
            window.location.assign('<?= esc(site_url('/login'), 'js') ?>');
            return true;
        }
        const ct = String(res.headers.get('content-type') || '').toLowerCase();
        if (ct.includes('text/html') && res.url) {
            try {
                const rawPath = new URL(res.url, window.location.origin).pathname;
                const bp = String(window.modulemngBasePath || '');
                const relPath = (bp && rawPath.startsWith(bp + '/')) ? rawPath.slice(bp.length) : rawPath;
                if (relPath === '/login' || relPath.startsWith('/login/') || relPath.startsWith('/auth/a/')) {
                    window.location.assign(res.url);
                    return true;
                }
            } catch (e) {}
        }
        return false;
    };

    /**
     * Send an AJAX JSON POST request with CSRF sync, `401` redirect guard,
     * non-retrying `FORBIDDEN` `403` detection, and `428` Sudo modal interception.
     *
     * @param {string} url Target endpoint URL
     * @param {Object} [payload={}] JSON request body fields
     * @param {boolean} [retryOn403=true] Whether to refresh CSRF and retry once on 403 CSRF failure
     * @param {Function|null} [onRetrySuccess=null] Optional callback invoked if retried via Sudo modal
     * @returns {Promise<Object>} Parsed JSON response payload
     */
    window.modulemngPostJson = function(url, payload, retryOn403, onRetrySuccess) {
        if (typeof retryOn403 === 'undefined') {
            retryOn403 = true;
        }
        const hdrName = window.modulemngCsrfHeader || 'X-CSRF-TOKEN';
        const metaToken = document.querySelector('meta[name="' + hdrName + '"]') || document.querySelector('meta[name="X-CSRF-TOKEN"]');
        const csrfHash = window.modulemngCsrfHash || (metaToken ? metaToken.getAttribute('content') : '');
        const bodyObj = Object.assign({}, payload || {});
        if (window.modulemngCsrfName && csrfHash) {
            bodyObj[window.modulemngCsrfName] = csrfHash;
        }
        const reqHeaders = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        reqHeaders[hdrName] = csrfHash;

        return fetch(url, {
            method: 'POST',
            headers: reqHeaders,
            body: JSON.stringify(bodyObj)
        }).then(function(res) {
            if (window.modulemngHandleAuthResponse(res)) {
                return { success: false, _authRedirect: true };
            }
            const rotatedHeader = res.headers.get(hdrName) || res.headers.get(hdrName.toLowerCase()) || '';
            return res.json().catch(function() { return {}; }).then(function(data) {
                const isForbidden403 = Boolean(
                    data && (
                        data.error_code === 'FORBIDDEN'
                        || data.code === 'FORBIDDEN'
                        || data.forbidden === true
                        || ((data.success === false || data.status === 'error')
                            && !/csrf|disallowed|securityexception/i.test(String(data.message || data.error || '')))
                    )
                );
                if (res.status === 403 && retryOn403 && !isForbidden403) {
                    return fetch('<?= esc(site_url('/modulemng/csrf'), 'js') ?>', {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    })
                    .then(function(r) { return r.json().catch(function() { return {}; }); })
                    .then(function(csrfData) {
                        const freshHash = (csrfData && (csrfData.csrfHash || csrfData.csrfToken || csrfData.hash)) || '';
                        if (!freshHash) {
                            return data;
                        }
                        window.syncModuleMngCsrf(csrfData, '');
                        return window.modulemngPostJson(url, payload, false, onRetrySuccess);
                    });
                }
                window.syncModuleMngCsrf(data, rotatedHeader);
                if (res.status === 428 || data?.sudoRequired) {
                    window.dispatchEvent(new CustomEvent('modulemng-sudo-required', {
                        detail: { url: url, payload: payload || {}, data: data, onSuccess: onRetrySuccess || null }
                    }));
                    return Object.assign({ success: false, _sudoHandled: true }, data);
                }
                return data;
            });
        });
    };
</script>
