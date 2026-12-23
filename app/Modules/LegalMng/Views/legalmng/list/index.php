<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('LegalMng.page_title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * LegalMng — Dual-Engine View Template (`legalmng/list/index.php`)
 *
 * - Vue Mode  : Includes `legalmng/list/content.php`
 * - HTML Mode : Renders the HTML + Alpine.js view + `legalmng/list/script.php`
 *
 * - Called By : `Modules\LegalMng\Controllers\LegalMngController`
 *
 * @var \CodeIgniter\View\View      $this
 * @var string|null                 $frontendEngine
 * @var string                      $viewFolder
 * @var string                      $subViewFolder
 * @var list<array<string, mixed>>  $legalPages
 * @var array<string, bool>         $policySettings
 * @var array<string, string>       $companyImprint
 * @var bool                        $canAction
 * @var bool|null                   $canView
 * @var bool|null                   $canHostPreview
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
    <?= $this->include("Modules\\LegalMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
    <div x-data="legalMngApp()" class="py-4 space-y-6 select-text">
        <!-- Header -->
        <div class="page-header">
            <div>
                <h1 class="page-title">
                    <div class="section-icon-box"><i class="pi pi-shield text-base"></i></div>
                    <span><?= esc(lang('LegalMng.page_title')) ?></span>
                </h1>
                <p class="page-subtitle"><?= esc(lang('LegalMng.page_subtitle')) ?></p>
                <nav class="mt-1">
                    <ol class="breadcrumb">
                        <li>
                            <a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link inline-flex items-center gap-1.5">
                                <i class="pi pi-home text-xs"></i>
                                <span><?= esc(lang('LegalMng.breadcrumb_home')) ?></span>
                            </a>
                        </li>
                        <li class="text-muted">/</li>
                        <li class="text-ld font-medium"><?= esc(lang('LegalMng.page_title')) ?></li>
                    </ol>
                </nav>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <template x-if="!canAction">
                    <span title="<?= esc(lang('LegalMng.readonly_tooltip'), 'attr') ?>" class="badge-warning"><i class="pi pi-eye text-xs"></i> <?= esc(lang('LegalMng.readonly_badge')) ?></span>
                </template>
                <template x-if="canHostPreview">
                    <a href="<?= esc(site_url('/preview-page/register'), 'attr') ?>" target="_blank" rel="noopener noreferrer" class="btn-outline">
                        <i class="pi pi-external-link text-xs"></i>
                        <span><?= esc(lang('LegalMng.btn_preview_register')) ?></span>
                    </a>
                </template>

                <template x-if="canAction && canView">
                    <button type="button" @click="openImprintModal()" class="btn-outline">
                        <i class="pi pi-building text-xs"></i>
                        <span><?= esc(lang('LegalMng.btn_company_imprint')) ?></span>
                    </button>
                </template>

                <template x-if="canAction">
                    <button type="button" :disabled="busyAction" @click="seedDefaults()" class="btn-outline disabled:opacity-50">
                        <i class="pi pi-sync text-xs"></i>
                        <span><?= esc(lang('LegalMng.btn_seed_defaults')) ?></span>
                    </button>
                </template>

                <template x-if="canAction">
                    <button type="button" @click="openModal()" class="btn">
                        <i class="pi pi-plus text-xs"></i>
                        <span><?= esc(lang('LegalMng.btn_new_page')) ?></span>
                    </button>
                </template>
            </div>
        </div>

        <!-- Feedback Alerts -->
        <div x-show="feedbackMsg !== ''" x-cloak x-transition class="alert-success justify-between text-xs">
            <div class="flex items-center gap-2">
                <i class="pi pi-check-circle"></i>
                <span x-text="feedbackMsg"></span>
            </div>
            <button type="button" @click="feedbackMsg = ''" aria-label="<?= esc(lang('App.header.close'), 'attr') ?>" class="text-successemphasis dark:text-success hover:opacity-75 cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <div x-show="errorMsg !== ''" x-cloak x-transition class="alert-error justify-between text-xs">
            <div class="flex items-center gap-2">
                <i class="pi pi-exclamation-triangle"></i>
                <span x-text="errorMsg"></span>
            </div>
            <button type="button" @click="errorMsg = ''" aria-label="<?= esc(lang('App.header.close'), 'attr') ?>" class="text-erroremphasis dark:text-error hover:opacity-75 cursor-pointer">
                <i class="pi pi-times text-xs"></i>
            </button>
        </div>

        <div x-show="!canView" x-cloak class="alert-info text-xs">
            <i class="pi pi-lock"></i>
            <span><?= esc(lang('LegalMng.view_masked_notice')) ?></span>
        </div>

        <!-- Global Legal Policies & Scope Filter Bar -->
        <div class="card card-body space-y-4">
            <div class="space-y-3 pb-4 border-b border-ld">
                <div>
                    <div class="text-xs font-bold text-ld flex items-center gap-1.5">
                        <i class="pi pi-verified text-primary"></i>
                        <span><?= esc(lang('LegalMng.policy_bar_title')) ?></span>
                    </div>
                    <p class="text-xs text-muted mt-0.5"><?= esc(lang('LegalMng.policy_bar_desc')) ?></p>
                </div>

                <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-ld">
                    <?php
                    $policyItems = [
                        ['key' => 'requireRegisterConsent', 'icon' => 'pi-check-square', 'label' => lang('LegalMng.policy_register_consent')],
                        ['key' => 'showPanelFooter', 'icon' => 'pi-link', 'label' => lang('LegalMng.policy_panel_footer')],
                        ['key' => 'showCookieBanner', 'icon' => 'pi-shield', 'label' => lang('LegalMng.policy_cookie_banner')],
                        ['key' => 'showMarketingConsent', 'icon' => 'pi-bell', 'label' => lang('LegalMng.policy_marketing_consent')],
                    ];
                    foreach ($policyItems as $pItem): ?>
                        <button
                            type="button"
                            :disabled="!canAction || busyAction"
                            :aria-pressed="policySettings.<?= esc($pItem['key']) ?> ? 'true' : 'false'"
                            :title="!canAction ? '<?= esc(lang('LegalMng.readonly_tooltip'), 'js') ?>' : ''"
                            @click="togglePolicy('<?= esc($pItem['key'], 'js') ?>')"
                            :class="[policySettings.<?= esc($pItem['key']) ?> ? 'bg-lightsuccess dark:bg-darksuccess border-success/30 text-successemphasis dark:text-success' : 'bg-lightgray dark:bg-darkgray/50 border-ld text-muted', canAction ? 'cursor-pointer' : 'cursor-default opacity-85']"
                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-md border text-xs font-semibold transition"
                        >
                            <i class="pi <?= esc($pItem['icon'], 'attr') ?> text-xs"></i>
                            <span><?= esc($pItem['label']) ?></span>
                            <span
                                :class="policySettings.<?= esc($pItem['key']) ?> ? 'bg-success text-white' : 'bg-bodytext/60 text-white'"
                                class="px-1.5 py-0.5 rounded text-xs font-bold"
                                x-text="policySettings.<?= esc($pItem['key']) ?> ? '<?= esc(lang('LegalMng.status_active'), 'js') ?>' : '<?= esc(lang('LegalMng.status_passive'), 'js') ?>'"
                            ></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- System Legal Rules Badge & Search Input -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="badge-md text-xs font-bold">
                        <i class="pi pi-shield text-xs"></i>
                        <span><?= esc(lang('LegalMng.page_title')) ?></span>
                        <span class="px-1.5 py-0.5 rounded-full text-xs bg-primary text-white" x-text="legalPages.length"></span>
                    </span>
                </div>

                <div class="relative w-full lg:w-72">
                    <i class="pi pi-search input-icon-left"></i>
                    <input type="text" x-model="searchQuery" placeholder="<?= esc(lang('LegalMng.search_placeholder'), 'attr') ?>" class="form-control pl-9 pr-8 py-2 text-xs" />
                    <button x-show="searchQuery !== ''" type="button" @click="searchQuery = ''" aria-label="<?= esc(lang('App.header.close'), 'attr') ?>" class="input-icon-right hover:text-ld cursor-pointer">
                        <i class="pi pi-times text-xs"></i>
                    </button>
                </div>
            </div>
        </div>

        <!-- Legal Pages Table -->
        <div class="card overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="table-header-row">
                            <th class="px-4 py-3 w-24 text-center"><?= esc(lang('LegalMng.col_order')) ?></th>
                            <th class="px-4 py-3 w-48"><?= esc(lang('LegalMng.col_scope_slug')) ?></th>
                            <th class="px-4 py-3"><?= esc(lang('LegalMng.col_content')) ?></th>
                            <th class="px-4 py-3 w-48"><?= esc(lang('LegalMng.col_visibility')) ?></th>
                            <th class="px-4 py-3 w-28 text-center"><?= esc(lang('LegalMng.col_status')) ?></th>
                            <th class="px-4 py-3 w-36 text-right"><?= esc(lang('LegalMng.col_actions')) ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
                        <template x-for="(row, idx) in filteredPages()" :key="row.id">
                            <tr class="table-row">
                                <td class="px-4 py-3 text-center">
                                    <div class="inline-flex items-center gap-1">
                                        <span class="px-2 py-0.5 rounded-md bg-lightgray dark:bg-darkgray font-mono font-bold text-ld" x-text="row.sort_order"></span>
                                        <template x-if="canAction">
                                            <div class="flex flex-col">
                                                <button type="button" :disabled="busyAction || (searchQuery === '' && idx === 0)" @click="reorderRow(row, 'up')" aria-label="<?= esc(lang('LegalMng.reorder_up'), 'attr') ?>" title="<?= esc(lang('LegalMng.reorder_up'), 'attr') ?>" class="text-muted hover:text-primary cursor-pointer leading-none p-0.5 disabled:opacity-35 disabled:cursor-default"><i class="pi pi-chevron-up text-xs"></i></button>
                                                <button type="button" :disabled="busyAction || (searchQuery === '' && idx === filteredPages().length - 1)" @click="reorderRow(row, 'down')" aria-label="<?= esc(lang('LegalMng.reorder_down'), 'attr') ?>" title="<?= esc(lang('LegalMng.reorder_down'), 'attr') ?>" class="text-muted hover:text-primary cursor-pointer leading-none p-0.5 disabled:opacity-35 disabled:cursor-default"><i class="pi pi-chevron-down text-xs"></i></button>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="w-7 h-7 rounded-lg bg-lightprimary text-primary flex items-center justify-center shrink-0"><i class="pi pi-file-edit text-xs"></i></span>
                                        <div>
                                            <div class="font-bold text-ld font-mono" x-text="row.slug"></div>
                                            <a :href="row.publicUrl || ('<?= esc(site_url('legal/'), 'js') ?>' + encodeURIComponent(row.slug))" target="_blank" rel="noopener noreferrer" class="text-xs text-primary hover:underline font-mono inline-flex items-center gap-1">
                                                <span x-text="'/legal/' + row.slug"></span>
                                                <i class="pi pi-external-link text-xs"></i>
                                            </a>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 space-y-1.5">
                                    <div class="font-bold text-ld flex items-start gap-2">
                                        <span class="badge-info font-mono shrink-0">TR</span>
                                        <span x-text="row.title_tr"></span>
                                    </div>
                                    <div x-show="row.content_tr" class="text-muted pl-7 line-clamp-2 text-xs" x-text="row.content_tr"></div>
                                    <template x-if="row.title_en">
                                        <div class="pt-1 border-t border-dashed border-ld text-muted">
                                            <div class="font-semibold flex items-start gap-2">
                                                <span class="badge-primary font-mono shrink-0">EN</span>
                                                <span x-text="row.title_en"></span>
                                            </div>
                                        </div>
                                    </template>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-col gap-1">
                                        <template x-if="Number(row.show_in_footer) === 1">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-lightprimary text-primary text-xs font-semibold w-fit">
                                                <i class="pi pi-link text-xs"></i>
                                                <span><?= esc(lang('LegalMng.badge_footer')) ?></span>
                                            </span>
                                        </template>
                                        <template x-if="Number(row.show_in_register) === 1">
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning text-xs font-semibold w-fit">
                                                <i class="pi pi-check-square text-xs"></i>
                                                <span><?= esc(lang('LegalMng.badge_register')) ?></span>
                                            </span>
                                        </template>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center">
                                    <button
                                        type="button"
                                        :disabled="!canAction || busyAction"
                                        :aria-pressed="Number(row.is_active) === 1 ? 'true' : 'false'"
                                        :title="!canAction ? '<?= esc(lang('LegalMng.readonly_tooltip'), 'js') ?>' : ''"
                                        @click="toggleActive(row)"
                                        :class="[Number(row.is_active) === 1 ? 'bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border-success/30' : 'bg-lightgray dark:bg-darkgray text-muted border-ld', canAction ? 'cursor-pointer' : 'cursor-default opacity-85']"
                                        class="px-2.5 py-1 rounded-full text-xs font-semibold border transition"
                                    >
                                        <span x-text="Number(row.is_active) === 1 ? '<?= esc(lang('LegalMng.status_active'), 'js') ?>' : '<?= esc(lang('LegalMng.status_passive'), 'js') ?>'"></span>
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <div class="table-actions">
                                        <a
                                            :href="row.publicUrl || ('<?= esc(site_url('legal/'), 'js') ?>' + encodeURIComponent(row.slug))"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="btn-action-view"
                                            title="<?= esc(lang('LegalMng.btn_view_page'), 'attr') ?>"
                                            aria-label="<?= esc(lang('LegalMng.btn_view_page'), 'attr') ?>"
                                        >
                                            <i class="pi pi-eye text-xs"></i>
                                        </a>
                                        <template x-if="canAction && canView">
                                            <button type="button" @click="openModal(row)" class="btn-action-edit" title="<?= esc(lang('App.action.edit'), 'attr') ?>" aria-label="<?= esc(lang('App.action.edit'), 'attr') ?>"><i class="pi pi-pencil text-xs"></i></button>
                                        </template>
                                        <template x-if="canAction">
                                            <button type="button" :disabled="busyAction" @click="openDeleteModal(row)" class="btn-action-delete disabled:opacity-50" title="<?= esc(lang('LegalMng.btn_delete'), 'attr') ?>" aria-label="<?= esc(lang('LegalMng.btn_delete'), 'attr') ?>"><i class="pi pi-trash text-xs"></i></button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filteredPages().length === 0">
                            <td colspan="6" class="empty-state"><?= esc(lang('LegalMng.empty_list')) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add / Edit Modal -->
        <template x-teleport="body">
            <div x-show="showModal" x-cloak @click.self="showModal = false" class="modal-backdrop">
                <div role="dialog" aria-modal="true" class="modal-card max-w-3xl max-h-[90vh] overflow-y-auto">
                    <div class="section-header">
                        <h3 class="text-sm font-bold text-ld flex items-center gap-2">
                            <i class="pi pi-shield text-primary"></i>
                            <span x-text="form.id > 0 ? '<?= esc(lang('LegalMng.modal_edit_title'), 'js') ?>' : '<?= esc(lang('LegalMng.modal_add_title'), 'js') ?>'"></span>
                        </h3>
                        <button type="button" @click="showModal = false" aria-label="<?= esc(lang('App.header.close'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times"></i></button>
                    </div>

                    <div class="space-y-3.5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_slug')) ?> *</label><input x-model="form.slug" type="text" maxlength="64" required placeholder="about, kvkk, terms, privacy" class="form-control text-xs font-mono" /></div>
                            <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_sort_order')) ?></label><input x-model.number="form.sort_order" type="number" min="1" max="999" class="form-control text-xs" /></div>
                        </div>

                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_title_tr')) ?> *</label><input x-model="form.title_tr" type="text" minlength="2" maxlength="255" required class="form-control text-xs" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_content_tr')) ?> *</label><textarea x-model="form.content_tr" rows="5" minlength="10" required class="form-control text-xs"></textarea></div>

                        <div class="pt-2 border-t border-ld"><label class="form-label text-xs"><?= esc(lang('LegalMng.field_title_en')) ?></label><input x-model="form.title_en" type="text" maxlength="255" class="form-control text-xs" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_content_en')) ?></label><textarea x-model="form.content_en" rows="4" class="form-control text-xs"></textarea></div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-ld">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" :checked="Boolean(form.show_in_footer)" @change="form.show_in_footer = $event.target.checked ? 1 : 0" class="form-check-input" />
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('LegalMng.field_show_footer')) ?></span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" :checked="Boolean(form.show_in_register)" @change="form.show_in_register = $event.target.checked ? 1 : 0" class="form-check-input" />
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('LegalMng.field_show_register')) ?></span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" :checked="Boolean(form.is_active)" @change="form.is_active = $event.target.checked ? 1 : 0" class="form-check-input" />
                                <span class="text-xs font-semibold text-ld"><?= esc(lang('LegalMng.field_active')) ?></span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="button" @click="showModal = false" class="btn-outline text-xs"><?= esc(lang('LegalMng.btn_cancel')) ?></button>
                        <button type="button" :disabled="saving" @click="savePage()" class="btn text-xs"><?= esc(lang('LegalMng.btn_save')) ?></button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Corporate Imprint & Data Controller Modal -->
        <template x-teleport="body">
            <div x-show="showImprintModal" x-cloak @click.self="showImprintModal = false" class="modal-backdrop">
                <div role="dialog" aria-modal="true" class="modal-card max-w-2xl max-h-[90vh] overflow-y-auto">
                    <div class="section-header">
                        <div>
                            <h3 class="text-sm font-bold text-ld flex items-center gap-2"><i class="pi pi-building text-primary"></i><span><?= esc(lang('LegalMng.imprint_modal_title')) ?></span></h3>
                            <p class="text-xs text-muted mt-0.5"><?= esc(lang('LegalMng.imprint_modal_desc')) ?></p>
                        </div>
                        <button type="button" @click="showImprintModal = false" aria-label="<?= esc(lang('App.header.close'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer"><i class="pi pi-times"></i></button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div class="sm:col-span-2"><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_name')) ?></label><input x-model="imprintForm.companyName" type="text" maxlength="255" class="form-control text-xs" /></div>
                        <div class="sm:col-span-2"><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_address')) ?></label><input x-model="imprintForm.companyAddress" type="text" maxlength="255" class="form-control text-xs" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_email')) ?></label><input x-model="imprintForm.companyEmail" type="email" maxlength="190" class="form-control text-xs font-mono" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_phone')) ?></label><input x-model="imprintForm.companyPhone" type="text" maxlength="64" inputmode="tel" class="form-control text-xs font-mono" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_tax_no')) ?></label><input x-model="imprintForm.companyTaxNo" type="text" maxlength="120" class="form-control text-xs font-mono" /></div>
                        <div><label class="form-label text-xs"><?= esc(lang('LegalMng.field_company_kep')) ?></label><input x-model="imprintForm.companyKep" type="email" maxlength="190" class="form-control text-xs font-mono" /></div>
                    </div>

                    <div class="form-actions">
                        <button type="button" @click="showImprintModal = false" class="btn-outline text-xs"><?= esc(lang('LegalMng.btn_cancel')) ?></button>
                        <button type="button" :disabled="saving" @click="saveImprint()" class="btn text-xs"><?= esc(lang('LegalMng.btn_save')) ?></button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Sudo Mode Verification Modal -->
        <template x-teleport="body">
            <div x-show="sudoModalOpen" x-cloak @click.self="sudoModalOpen = false" class="modal-backdrop">
                <div role="dialog" aria-modal="true" class="modal-card max-w-md space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="section-icon-box-warning w-10 h-10 shrink-0"><i class="pi pi-lock text-base"></i></div>
                        <div>
                            <h3 class="text-sm font-bold text-ld"><?= esc(lang('LegalMng.sudo_title')) ?></h3>
                            <p class="text-xs text-muted mt-0.5"><?= esc(lang('LegalMng.sudo_desc')) ?></p>
                        </div>
                    </div>

                    <div x-show="sudoError !== ''" x-cloak class="alert-error text-xs">
                        <i class="pi pi-exclamation-triangle"></i>
                        <span x-text="sudoError"></span>
                    </div>

                    <div>
                        <label class="form-label text-xs"><?= esc(lang('LegalMng.sudo_password_label')) ?></label>
                        <input x-model="sudoPassword" @keydown.enter.prevent="submitSudo()" type="password" maxlength="72" autocomplete="current-password" placeholder="<?= esc(lang('LegalMng.sudo_password_placeholder'), 'attr') ?>" class="form-control text-xs" />
                    </div>

                    <div class="form-actions">
                        <button type="button" @click="sudoModalOpen = false" class="btn-outline text-xs"><?= esc(lang('LegalMng.btn_cancel')) ?></button>
                        <button type="button" :disabled="sudoSubmitting" @click="submitSudo()" class="btn text-xs">
                            <i class="pi pi-shield text-xs"></i>
                            <span><?= esc(lang('LegalMng.sudo_confirm_btn')) ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- Delete Confirmation Modal -->
        <template x-teleport="body">
            <div x-show="deleteModalOpen" x-cloak @click.self="deleteModalOpen = false; deleteTarget = null" class="modal-backdrop">
                <div role="dialog" aria-modal="true" class="modal-card max-w-md space-y-5 relative overflow-hidden">
                    <div class="flex items-start gap-4">
                        <div class="section-icon-box-error w-12 h-12 text-xl shrink-0">
                            <i class="pi pi-exclamation-triangle"></i>
                        </div>
                        <div class="space-y-1">
                            <h3 class="font-bold text-sm text-ld"><?= esc(lang('LegalMng.delete_confirm_title')) ?></h3>
                            <p class="text-xs text-muted leading-relaxed"><?= esc(lang('LegalMng.delete_confirm_desc')) ?></p>
                        </div>
                    </div>
                    <div x-show="deleteTarget" class="p-3 rounded-md bg-lightgray dark:bg-darkgray/30 border border-ld font-mono text-xs font-semibold text-ld truncate" x-text="deleteTarget ? (deleteTarget.title_tr || deleteTarget.slug) : ''"></div>
                    <div class="form-actions">
                        <button type="button" @click="deleteModalOpen = false; deleteTarget = null" class="btn-outline"><?= esc(lang('LegalMng.btn_cancel')) ?></button>
                        <button type="button" @click="confirmDelete()" class="btn-error">
                            <i class="pi pi-trash text-xs"></i>
                            <span><?= esc(lang('LegalMng.btn_delete')) ?></span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </div>

    <?= $this->include("Modules\\LegalMng\\Views\\{$viewFolder}\\{$subViewFolder}\\script"); ?>
<?php endif; ?>
<?= $this->endSection() ?>
