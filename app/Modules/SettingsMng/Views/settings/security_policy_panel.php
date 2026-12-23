<?php
/**
 * Site Settings — Security Shield, Auto-Ban & Retention Policies Panel (`settings/security_policy_panel.php`)
 *
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php` (HTML + Alpine.js mode, Tab 3 `security`)
 * - Endpoint    : `POST /settings/security-policy` (`superadmin` + Sudo Mode password confirmation)
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null                $canAccessAuditMng
 */
?>
<div x-show="activeTab === 'security'" x-cloak class="mt-6 space-y-6">
    <div class="card card-body p-6 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-ld">
            <div class="flex items-center gap-3">
                <div class="section-icon-box-warning">
                    <i class="pi pi-lock text-base"></i>
                </div>
                <div>
                    <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.sec_policy.title')) ?></h2>
                    <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.sec_policy.subtitle')) ?></p>
                </div>
            </div>
            <?php if (! empty($canAccessAuditMng)): ?>
            <a href="<?= esc(site_url('/auditmng'), 'attr') ?>" class="btn-outline-sm shrink-0">
                <i class="pi pi-shield text-primary text-xs"></i>
                <span><?= esc(lang('Settings.sec_policy.manage_audit_btn')) ?></span>
            </a>
            <?php endif; ?>
        </div>

        <div x-show="!(canAction && isSuperadmin)" x-cloak class="alert-warning text-xs font-medium">
            <i class="pi pi-info-circle"></i>
            <span><?= esc(lang('Settings.sec_policy.superadmin_notice')) ?></span>
        </div>

        <div x-show="secPolicySuccess !== ''" x-cloak class="alert-success text-xs font-semibold">
            <i class="pi pi-check-circle"></i>
            <span x-text="secPolicySuccess"></span>
        </div>

        <div x-show="secPolicyError !== ''" x-cloak class="alert-error text-xs font-semibold">
            <i class="pi pi-exclamation-triangle"></i>
            <span x-text="secPolicyError"></span>
        </div>

        <div @input="secPolicyDirty = true" @change="secPolicyDirty = true" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.auto_ban_minutes')) ?> (1–1440)</span>
                    <button type="button" @click="focusSecPolicyHelp('auto_ban')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="1" max="1440" x-model.number="securityPolicy.autoBanMinutes" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.global_get_limit')) ?> (60–1000)</span>
                    <button type="button" @click="focusSecPolicyHelp('global_get')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="60" max="1000" x-model.number="securityPolicy.globalGetLimitPerMinute" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.csp_mode')) ?></span>
                    <button type="button" @click="focusSecPolicyHelp('csp_mode')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <select x-model="securityPolicy.cspMode" :disabled="!(canAction && isSuperadmin)" class="form-select text-xs cursor-pointer">
                    <option value="enforce"><?= esc(lang('Settings.sec_policy.csp_enforce')) ?></option>
                    <option value="report_only"><?= esc(lang('Settings.sec_policy.csp_report_only')) ?></option>
                </select>
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.strike_honeypot')) ?> (1–10)</span>
                    <button type="button" @click="focusSecPolicyHelp('honeypot')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="1" max="10" x-model.number="securityPolicy.strikeHoneypot" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.strike_host_scope')) ?> (3–50)</span>
                    <button type="button" @click="focusSecPolicyHelp('host_scope')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="3" max="50" x-model.number="securityPolicy.strikeHostScope" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.strike_403')) ?> (5–50)</span>
                    <button type="button" @click="focusSecPolicyHelp('http_403')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="5" max="50" x-model.number="securityPolicy.strikeHttp403" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.strike_404')) ?> (10–100)</span>
                    <button type="button" @click="focusSecPolicyHelp('http_404')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="10" max="100" x-model.number="securityPolicy.strikeHttp404" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.sudo_ttl_minutes')) ?> (5–60)</span>
                    <button type="button" @click="focusSecPolicyHelp('sudo_ttl')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="5" max="60" x-model.number="securityPolicy.sudoTtlMinutes" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
            <div>
                <label class="form-label flex items-center gap-1.5">
                    <span><?= esc(lang('Settings.sec_policy.audit_retention_days')) ?> (30–3650)</span>
                    <button type="button" @click="focusSecPolicyHelp('audit_retention')" aria-label="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>" class="text-muted hover:text-primary transition-colors cursor-pointer" title="<?= esc(lang('Settings.sec_policy.help_tooltip'), 'attr') ?>"><i class="pi pi-question-circle text-xs"></i></button>
                </label>
                <input type="number" min="30" max="3650" x-model.number="securityPolicy.auditRetentionDays" :disabled="!(canAction && isSuperadmin)" class="form-control text-xs">
            </div>
        </div>

        <div class="pt-4 border-t border-ld space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-muted"><?= esc(lang('Settings.sec_policy.core_locked_title')) ?></h3>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                <div class="surface-box flex items-center justify-between gap-2">
                    <span class="text-muted"><?= esc(lang('Settings.sec_policy.core_session_label')) ?></span>
                    <span class="badge-neutral font-mono" x-text="(coreSecuritySummary.sessionMinutes || 120) + ' <?= esc(lang('Settings.sec_policy.unit_min'), 'js') ?>'"></span>
                </div>
                <div class="surface-box flex items-center justify-between gap-2">
                    <span class="text-muted"><?= esc(lang('Settings.sec_policy.core_unused_pat')) ?></span>
                    <span class="badge-neutral font-mono" x-text="(coreSecuritySummary.unusedPatDays || 30) + ' <?= esc(lang('Settings.sec_policy.unit_day'), 'js') ?>'"></span>
                </div>
                <div class="surface-box flex items-center justify-between gap-2">
                    <span class="text-muted"><?= esc(lang('Settings.sec_policy.core_default_pat')) ?></span>
                    <span class="badge-neutral font-mono" x-text="(coreSecuritySummary.defaultPatDays || 90) + ' <?= esc(lang('Settings.sec_policy.unit_day'), 'js') ?>'"></span>
                </div>
                <div class="surface-box flex items-center justify-between gap-2">
                    <span class="text-muted"><?= esc(lang('Settings.sec_policy.core_honeypot_hmac')) ?></span>
                    <span class="badge-success"><?= esc(lang('Settings.sec_policy.core_active')) ?></span>
                </div>
            </div>
        </div>

        <div x-show="canAction && isSuperadmin" class="flex justify-end pt-2">
            <button type="button" @click="saveSecurityPolicy()" :disabled="isSavingSecPolicy" class="btn text-xs font-semibold cursor-pointer disabled:opacity-50">
                <i class="pi text-xs" :class="isSavingSecPolicy ? 'pi-spin pi-spinner' : 'pi-shield'"></i>
                <span x-text="isSavingSecPolicy ? '<?= esc(lang('Settings.sec_policy.saving_btn'), 'js') ?>' : '<?= esc(lang('Settings.sec_policy.save_btn'), 'js') ?>'"><?= esc(lang('Settings.sec_policy.save_btn')) ?></span>
            </button>
        </div>

        <!-- Collapsible Reference Guide -->
        <div class="pt-4 border-t border-ld space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i class="pi pi-book text-primary text-xs"></i>
                    <div>
                        <h3 class="text-xs font-bold text-ld"><?= esc(lang('Settings.sec_policy.help_title')) ?></h3>
                        <p class="text-xs text-muted"><?= esc(lang('Settings.sec_policy.help_subtitle')) ?></p>
                    </div>
                </div>
                <button type="button" @click="secHelpOpen = !secHelpOpen" class="btn-outline-sm shrink-0">
                    <i class="pi text-xs" :class="secHelpOpen ? 'pi-chevron-up' : 'pi-chevron-down'"></i>
                    <span x-text="secHelpOpen ? '<?= esc(lang('Settings.sec_policy.help_toggle_hide'), 'js') ?>' : '<?= esc(lang('Settings.sec_policy.help_toggle_show'), 'js') ?>'"></span>
                </button>
            </div>
            <?php
                $secHelpItems = [
                    ['key' => 'auto_ban', 'title' => lang('Settings.sec_policy.auto_ban_minutes'), 'range' => '1–1440 ' . lang('Settings.sec_policy.unit_min'), 'desc' => lang('Settings.sec_policy.help_auto_ban')],
                    ['key' => 'global_get', 'title' => lang('Settings.sec_policy.global_get_limit'), 'range' => '60–1000 /' . lang('Settings.sec_policy.unit_min'), 'desc' => lang('Settings.sec_policy.help_global_get')],
                    ['key' => 'csp_mode', 'title' => lang('Settings.sec_policy.csp_mode'), 'range' => 'enforce | report_only', 'desc' => lang('Settings.sec_policy.help_csp_mode')],
                    ['key' => 'honeypot', 'title' => lang('Settings.sec_policy.strike_honeypot'), 'range' => '1–10', 'desc' => lang('Settings.sec_policy.help_honeypot')],
                    ['key' => 'host_scope', 'title' => lang('Settings.sec_policy.strike_host_scope'), 'range' => '3–50', 'desc' => lang('Settings.sec_policy.help_host_scope')],
                    ['key' => 'http_403', 'title' => lang('Settings.sec_policy.strike_403'), 'range' => '5–50', 'desc' => lang('Settings.sec_policy.help_403')],
                    ['key' => 'http_404', 'title' => lang('Settings.sec_policy.strike_404'), 'range' => '10–100', 'desc' => lang('Settings.sec_policy.help_404')],
                    ['key' => 'sudo_ttl', 'title' => lang('Settings.sec_policy.sudo_ttl_minutes'), 'range' => '5–60 ' . lang('Settings.sec_policy.unit_min'), 'desc' => lang('Settings.sec_policy.help_sudo_ttl')],
                    ['key' => 'audit_retention', 'title' => lang('Settings.sec_policy.audit_retention_days'), 'range' => '30–3650 ' . lang('Settings.sec_policy.unit_day'), 'desc' => lang('Settings.sec_policy.help_audit_retention')],
                ];
            ?>
            <div x-show="secHelpOpen" x-cloak class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3 text-xs">
                <?php foreach ($secHelpItems as $hItem): ?>
                <div id="sec-help-<?= esc($hItem['key'], 'attr') ?>" :class="activeSecHelpKey === '<?= esc($hItem['key'], 'js') ?>' ? 'border-primary bg-lightprimary/40 dark:bg-darkprimary/30' : 'border-ld bg-lightgray/50 dark:bg-darkgray/30'" class="rounded-md border p-3.5 space-y-1.5 transition-colors">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-ld"><?= esc($hItem['title']) ?></span>
                        <span class="badge-neutral font-mono shrink-0"><?= esc($hItem['range']) ?></span>
                    </div>
                    <p class="text-muted leading-relaxed"><?= esc($hItem['desc']) ?></p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Sudo Mode Confirmation Modal for Security Policy Updates -->
    <template x-teleport="body">
        <div
            x-show="secSudoModalOpen"
            x-cloak
            @click.self="secSudoModalOpen = false"
            @keydown.escape.window="secSudoModalOpen = false"
            role="dialog"
            aria-modal="true"
            class="modal-backdrop"
        >
            <div class="modal-card max-w-md p-6 space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
                        <div>
                            <h3 class="text-base font-bold text-ld"><?= esc(lang('Settings.sec_policy.sudo_title')) ?></h3>
                            <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.sec_policy.sudo_desc')) ?></p>
                        </div>
                    </div>
                    <button type="button" @click="secSudoModalOpen = false" aria-label="<?= esc(lang('Settings.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
                        <i class="pi pi-times text-base"></i>
                    </button>
                </div>
                <div @keydown.enter.prevent="submitSecuritySudo()" class="space-y-4">
                    <div>
                        <label for="settings-sec-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
                        <input id="settings-sec-sudo-pwd" type="password" maxlength="72" x-model="secSudoPassword" autocomplete="current-password" class="form-control text-sm">
                        <p x-show="secSudoError !== ''" x-cloak class="form-error mt-1" x-text="secSudoError"></p>
                    </div>
                    <div class="form-actions">
                        <button type="button" @click="secSudoModalOpen = false" class="btn-outline">
                            <span><?= esc(lang('Settings.cancel_btn')) ?></span>
                        </button>
                        <button type="button" @click="submitSecuritySudo()" :disabled="isSavingSecPolicy" class="btn">
                            <i class="pi pi-check text-xs"></i>
                            <span><?= esc(lang('Settings.sec_policy.sudo_confirm_btn')) ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
