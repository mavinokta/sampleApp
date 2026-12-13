<?php
/**
 * ============================================================================
 * ModuleMng — Module Edit & Lifecycle Action Scripts (`modulemng/edit/script.php`)
 * ============================================================================
 * Included By: `Modules\ModuleMng\Views\modulemng\edit\index`
 *
 * Provides live AJAX action handlers for module feature toggles, status switches,
 * SQL/Menu/RBAC sync, install/uninstall/update lifecycle, and identity saving
 * without triggering full-page reloads.
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<script <?= csp_script_nonce() ?>>
    /**
     * Broadcast updated module registry state and feedback banner to Alpine components.
     * Ignores intermediate Sudo/Auth intercepts that open dedicated dialogs/redirects.
     *
     * @param {Object} data JSON response returned by backend action endpoints
     * @param {string} [fallbackTitle=''] Default notification message
     * @returns {void}
     */
    window.modulemngEmitLiveUpdate = function(data, fallbackTitle = '') {
        if (!data || typeof data !== 'object' || data._authRedirect || data._sudoHandled) {
            return;
        }
        window.dispatchEvent(new CustomEvent('modulemng-state-updated', { detail: data }));
        window.dispatchEvent(new CustomEvent('modulemng-banner', {
            detail: {
                type: data.success ? 'success' : 'error',
                text: data.message || fallbackTitle
            }
        }));
    };

    /**
     * Toggle a single module UI/menu feature live via AJAX POST.
     *
     * @param {string} modKey Module key identifier
     * @param {string} feature Feature identifier (`landing`, `dashboard`, etc.)
     * @param {boolean} enableState Target boolean activation state
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @returns {void}
     */
    window.toggleModuleFeature = function(modKey, feature, enableState, btnEl) {
        if (!window.__modulemngCanAction || !modKey || !feature) {
            return;
        }
        if (btnEl) {
            btnEl.disabled = true;
        }

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/toggle-module-feature/'), 'js') ?>' + encodeURIComponent(modKey),
            { feature: feature, active: enableState }
        )
        .then(function(data) {
            window.modulemngEmitLiveUpdate(
                data,
                data.success ? '<?= esc(lang('ModuleMng.feature_updated'), 'js') ?>' : '<?= esc(lang('ModuleMng.feature_failed'), 'js') ?>'
            );
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            if (btnEl) {
                btnEl.disabled = false;
            }
        });
    };

    /**
     * Toggle an installed module's active/passive state live via AJAX POST.
     *
     * @param {string} modKey Module key identifier
     * @param {boolean} enableState Target enabled boolean state
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @returns {void}
     */
    window.toggleModuleStatus = function(modKey, enableState, btnEl) {
        if (!window.__modulemngCanAction || !modKey) {
            return;
        }
        if (btnEl) {
            btnEl.disabled = true;
        }

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/toggle-module/'), 'js') ?>' + encodeURIComponent(modKey),
            { enabled: enableState }
        )
        .then(function(data) {
            window.modulemngEmitLiveUpdate(
                data,
                data.success ? '<?= esc(lang('ModuleMng.status_updated'), 'js') ?>' : '<?= esc(lang('ModuleMng.status_failed'), 'js') ?>'
            );
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            if (btnEl) {
                btnEl.disabled = false;
            }
        });
    };

    /**
     * Synchronize module SQL schema, menu items, or RBAC permissions live via AJAX POST.
     *
     * @param {string} modKey Module key identifier
     * @param {string|HTMLButtonElement} scope Sync scope (`all`, `sql`, `menu`, `rbac`)
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @returns {void}
     */
    window.syncModuleSetup = function(modKey, scope, btnEl) {
        if (!window.__modulemngCanAction || !modKey) {
            return;
        }
        if (typeof scope === 'object' && scope !== null) {
            btnEl = scope;
            scope = 'all';
        }
        const icon = btnEl ? btnEl.querySelector('i') : null;
        if (btnEl) {
            btnEl.disabled = true;
        }
        if (icon) {
            icon.className = 'pi pi-spin pi-spinner text-xs';
        }

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/sync-module/'), 'js') ?>' + encodeURIComponent(modKey),
            { scope: scope || 'all' }
        )
        .then(function(data) {
            const titleTxt = data.success
                ? '<?= esc(lang('ModuleMng.sync_success'), 'js') ?>'
                : '<?= esc(lang('ModuleMng.sync_failed'), 'js') ?>';
            window.modulemngEmitLiveUpdate(data, titleTxt);
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            if (btnEl) {
                btnEl.disabled = false;
            }
            if (icon) {
                icon.className = 'pi pi-refresh text-xs';
            }
        });
    };

    /**
     * Install an uninstalled module and update state live via AJAX POST.
     *
     * @param {string} modKey Module key identifier
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @returns {void}
     */
    window.installModuleSetup = function(modKey, btnEl) {
        if (!window.__modulemngCanAction || !modKey) {
            return;
        }
        const icon = btnEl ? btnEl.querySelector('i') : null;
        if (btnEl) {
            btnEl.disabled = true;
        }
        if (icon) {
            icon.className = 'pi pi-spin pi-spinner text-xs';
        }

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/install-module/'), 'js') ?>' + encodeURIComponent(modKey),
            {}
        )
        .then(function(data) {
            if (data.success) {
                try {
                    sessionStorage.setItem('modulemng_subtab', 'active');
                } catch (e) {}
            }
            const titleTxt = data.success
                ? '<?= esc(lang('ModuleMng.install_success'), 'js') ?>'
                : '<?= esc(lang('ModuleMng.install_failed'), 'js') ?>';
            window.modulemngEmitLiveUpdate(data, titleTxt);
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            if (btnEl) {
                btnEl.disabled = false;
            }
            if (icon) {
                icon.className = 'pi pi-download text-xs';
            }
        });
    };

    /**
     * Uninstall a disabled non-core module after Tailwind modal confirmation (and Sudo Mode if required).
     *
     * @param {string} modKey Module key identifier
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @param {Object|null} [alpineData=null] Optional Alpine data context
     * @returns {void}
     */
    window.uninstallModuleSetup = function(modKey, btnEl, alpineData) {
        if (!window.__modulemngCanAction || !modKey) {
            return;
        }
        const onUninstallSuccess = function() {
            try {
                sessionStorage.setItem('modulemng_subtab', 'uninstalled');
                sessionStorage.removeItem('modulemng_edit_key');
            } catch (e) {}
            if (alpineData && typeof alpineData.closeEditModal === 'function') {
                alpineData.closeEditModal();
                alpineData.moduleSubTab = 'uninstalled';
            }
        };

        const executeUninstall = function(purgeFlag) {
            const icon = btnEl ? btnEl.querySelector('i') : null;
            if (btnEl) {
                btnEl.disabled = true;
            }
            if (icon) {
                icon.className = 'pi pi-spin pi-spinner text-xs';
            }

            window.modulemngPostJson(
                '<?= esc(site_url('/modulemng/uninstall-module/'), 'js') ?>' + encodeURIComponent(modKey),
                { purge: Boolean(purgeFlag) },
                true,
                onUninstallSuccess
            )
            .then(function(data) {
                if (data && data.success) {
                    onUninstallSuccess();
                }
                const titleTxt = data.success
                    ? '<?= esc(lang('ModuleMng.uninstall_success'), 'js') ?>'
                    : '<?= esc(lang('ModuleMng.uninstall_failed'), 'js') ?>';
                window.modulemngEmitLiveUpdate(data, titleTxt);
            })
            .catch(function() {
                const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
                window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
            })
            .finally(function() {
                if (btnEl) {
                    btnEl.disabled = false;
                }
                if (icon) {
                    icon.className = 'pi pi-trash text-xs';
                }
            });
        };

        window.dispatchEvent(new CustomEvent('modulemng-confirm-uninstall', {
            detail: { key: modKey, execute: executeUninstall }
        }));
    };

    /**
     * Run a module version update live via AJAX POST.
     *
     * @param {string} modKey Module key identifier
     * @param {HTMLButtonElement|null} btnEl Triggering button element
     * @returns {void}
     */
    window.updateModuleSetup = function(modKey, btnEl) {
        if (!window.__modulemngCanAction || !modKey) {
            return;
        }
        const icon = btnEl ? btnEl.querySelector('i') : null;
        if (btnEl) {
            btnEl.disabled = true;
        }
        if (icon) {
            icon.className = 'pi pi-spin pi-spinner text-xs';
        }

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/update-module/'), 'js') ?>' + encodeURIComponent(modKey),
            {}
        )
        .then(function(data) {
            const titleTxt = data.success
                ? '<?= esc(lang('ModuleMng.update_success'), 'js') ?>'
                : '<?= esc(lang('ModuleMng.update_failed'), 'js') ?>';
            window.modulemngEmitLiveUpdate(data, titleTxt);
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            if (btnEl) {
                btnEl.disabled = false;
            }
            if (icon) {
                icon.className = 'pi pi-arrow-circle-up text-xs';
            }
        });
    };

    /**
     * Persist module metadata from the Edit Workspace with optimistic concurrency lock.
     *
     * @param {Object} alpineData Alpine component state object containing `editModal`
     * @returns {void}
     */
    window.saveModuleInfoModal = function(alpineData) {
        if (!window.__modulemngCanAction || !alpineData || !alpineData.editModal || !alpineData.editModal.key) {
            return;
        }
        const m = alpineData.editModal;
        m.saving = true;

        window.modulemngPostJson(
            '<?= esc(site_url('/modulemng/update-module-info/'), 'js') ?>' + encodeURIComponent(m.key),
            {
                moduleTitle: m.title,
                moduleDescription: m.description,
                moduleIcon: m.icon,
                moduleColor: m.color,
                moduleSiteTitle: m.siteTitle,
                moduleSiteSlogan: m.siteSlogan,
                expectedUpdatedAt: m.updatedAt || ''
            }
        )
        .then(function(data) {
            if (data && data.success && typeof window.modulemngEditSnapshot === 'function') {
                alpineData.editInfoSnapshot = window.modulemngEditSnapshot(m);
            }
            const titleTxt = data.success
                ? '<?= esc(lang('ModuleMng.info_updated'), 'js') ?>'
                : '<?= esc(lang('ModuleMng.info_failed'), 'js') ?>';
            window.modulemngEmitLiveUpdate(data, titleTxt);
        })
        .catch(function() {
            const errTxt = '<?= esc(lang('ModuleMng.conn_error'), 'js') ?>';
            window.modulemngEmitLiveUpdate({ success: false, message: errTxt }, errTxt);
        })
        .finally(function() {
            m.saving = false;
        });
    };
</script>
