<?php
/**
 * Site Settings — Subdomain & Multi-Host Profiles Tab (`settings/host_profiles_tab.php`)
 *
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php` (HTML + Alpine.js mode)
 * - Purpose     : Summary table + Add/Edit Modal with interactive domain chips & color swatches.
 *
 * @var \CodeIgniter\View\View      $this
 * @var list<array<string, mixed>>    $landingOptions
 * @var list<array<string, string>>   $colorThemes
 */
?>
<!-- TAB 5: SUBDOMAIN & MULTI-HOST PROFILES -->
<div x-show="activeTab === 'hosts'" x-cloak class="space-y-6">
 <div class="card card-body p-6 space-y-5">
  <div class="page-header pb-4 border-b border-ld">
   <div class="flex items-center gap-3">
    <div class="section-icon-box">
     <i class="pi pi-sitemap text-base"></i>
    </div>
    <div>
     <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.hosts_title')) ?></h2>
     <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.hosts_subtitle')) ?></p>
    </div>
   </div>
   <div class="flex flex-wrap items-center gap-2">
    <span class="badge-neutral font-mono">
     <i class="pi pi-globe text-xs"></i>
     <span><?= esc(lang('Settings.hosts_current_host')) ?>: <strong x-text="currentHost || '-'"></strong></span>
    </span>
    <button
     type="button"
     x-show="canAction && isSuperadmin && currentHost && !isHostCovered(currentHost)"
     @click="addMainDomainProfile()"
     class="btn-outline-sm"
    >
     <i class="pi pi-home text-xs"></i>
     <span><?= esc(lang('Settings.hosts_add_main_btn')) ?></span>
    </button>
    <button x-show="canAction && isSuperadmin" type="button" @click="openCreateHostModal()" class="btn-sm">
     <i class="pi pi-plus text-xs"></i>
     <span><?= esc(lang('Settings.hosts_add_btn')) ?></span>
    </button>
   </div>
  </div>

  <div class="alert-info text-xs">
   <i class="pi pi-info-circle text-info shrink-0 mt-0.5"></i>
   <span><?= esc(lang('Settings.hosts_cookie_hint')) ?></span>
  </div>

  <div x-show="!(canAction && isSuperadmin)" x-cloak class="alert-warning text-xs font-medium">
   <i class="pi pi-info-circle"></i>
   <span><?= esc(lang('Settings.hosts_superadmin_notice')) ?></span>
  </div>

  <div x-show="hostsSuccess" x-cloak class="alert-success text-xs font-semibold">
   <i class="pi pi-check-circle text-success"></i>
   <span x-text="hostsSuccess"></span>
  </div>
  <div x-show="hostsError" x-cloak class="alert-error text-xs font-semibold">
   <i class="pi pi-exclamation-triangle text-error"></i>
   <span x-text="hostsError"></span>
  </div>

  <!-- Summary Table (Fallback Row + Configured Profiles) -->
  <div class="overflow-x-auto rounded-md border border-ld">
   <table class="w-full text-left border-collapse">
    <thead>
     <tr class="table-header-row">
      <th class="px-4 py-3"><?= esc(lang('Settings.hosts_col_profile')) ?></th>
      <th class="px-4 py-3"><?= esc(lang('Settings.hosts_col_domains')) ?></th>
      <th class="px-4 py-3"><?= esc(lang('Settings.hosts_col_theme')) ?></th>
      <th class="px-4 py-3 text-center"><?= esc(lang('Settings.hosts_col_admin')) ?></th>
      <th class="px-4 py-3"><?= esc(lang('Settings.hosts_col_modules')) ?></th>
      <th x-show="canAction && isSuperadmin" class="px-4 py-3 text-right"><?= esc(lang('Settings.hosts_col_actions')) ?></th>
     </tr>
    </thead>
    <tbody class="divide-y divide-border dark:divide-darkborder text-xs">
     <!-- Pinned Read-Only Global Default Fallback Row -->
     <tr class="table-row bg-lightgray/40 dark:bg-darkgray/30">
      <td class="px-4 py-3">
       <div class="font-semibold text-ld"><?= esc(lang('Settings.hosts_default_row_title')) ?></div>
      </td>
      <td class="px-4 py-3">
       <span class="badge-neutral font-mono"><?= esc(lang('Settings.hosts_default_row_domain')) ?></span>
      </td>
      <td class="px-4 py-3 text-muted"><?= esc(lang('Settings.hosts_inherit_default')) ?></td>
      <td class="px-4 py-3 text-center">
       <span class="badge-success"><?= esc(lang('Settings.hosts_admin_open')) ?></span>
      </td>
      <td class="px-4 py-3">
       <span class="badge-primary"><?= esc(lang('Settings.hosts_all_modules')) ?></span>
      </td>
      <td x-show="canAction && isSuperadmin" class="px-4 py-3 text-right text-muted font-mono">—</td>
     </tr>

     <!-- Configured Host Profile Rows -->
     <template x-for="(prof, idx) in hostProfiles" :key="prof.id || idx">
      <tr class="table-row">
       <td class="px-4 py-3">
        <div class="font-bold text-ld" x-text="prof.label || (prof.hosts && prof.hosts[0]) || '-'"></div>
        <div x-show="prof.siteTitle" class="text-xs text-muted mt-0.5" x-text="prof.siteTitle"></div>
       </td>
       <td class="px-4 py-3">
        <div class="flex flex-wrap gap-1.5">
         <template x-for="h in (prof.hosts || [])" :key="h">
          <span
           :class="h === currentHost ? 'badge-primary font-mono' : 'badge-neutral font-mono'"
           x-text="h"
          ></span>
         </template>
        </div>
       </td>
       <td class="px-4 py-3">
        <div class="flex items-center gap-2">
         <span
          x-show="prof.colorTheme"
          class="w-3 h-3 rounded-full shrink-0 border border-ld"
          :class="getColorSwatchClass(prof.colorTheme)"
         ></span>
         <span class="text-ld" x-text="getLandingLabel(prof.landingTheme)"></span>
        </div>
       </td>
       <td class="px-4 py-3 text-center">
        <span
         :class="prof.allowAdmin ? 'badge-success' : 'badge-neutral'"
         x-text="prof.allowAdmin ? '<?= esc(lang('Settings.hosts_admin_open'), 'js') ?>' : '<?= esc(lang('Settings.hosts_admin_closed'), 'js') ?>'"
        ></span>
       </td>
       <td class="px-4 py-3">
        <span
         x-show="prof.allModules"
         class="badge-primary"
        ><?= esc(lang('Settings.hosts_all_modules')) ?></span>
        <div x-show="!prof.allModules" class="flex flex-wrap gap-1">
         <template x-for="mKey in (prof.allowedModules || [])" :key="mKey">
          <span class="badge-neutral font-mono" x-text="mKey"></span>
         </template>
        </div>
       </td>
       <td x-show="canAction && isSuperadmin" class="px-4 py-3 text-right whitespace-nowrap">
        <div class="table-actions">
         <button
          type="button"
          @click="openEditHostModal(idx)"
          class="btn-action-edit"
          aria-label="<?= esc(lang('App.edit'), 'attr') ?>"
          title="<?= esc(lang('App.edit'), 'attr') ?>"
         >
          <i class="pi pi-pencil text-xs"></i>
         </button>
         <button
          type="button"
          @click="openDeleteHostModal(idx)"
          class="btn-action-delete"
          aria-label="<?= esc(lang('Settings.hosts_delete_btn'), 'attr') ?>"
          title="<?= esc(lang('Settings.hosts_delete_btn'), 'attr') ?>"
         >
          <i class="pi pi-trash text-xs"></i>
         </button>
        </div>
       </td>
      </tr>
     </template>
    </tbody>
   </table>
  </div>
 </div>

 <!-- Add / Edit Host Profile Modal -->
 <template x-teleport="body">
  <div
   x-show="hostModal.open"
   x-cloak
   @click.self="hostModal.open = false"
   @keydown.escape.window="hostModal.open = false"
   role="dialog"
   aria-modal="true"
   class="modal-backdrop"
  >
   <div class="modal-card max-w-2xl w-full p-6 space-y-5">
    <div class="section-header">
     <h3 class="text-sm font-bold text-ld flex items-center gap-2">
      <i class="pi pi-sitemap text-primary"></i>
      <span x-text="hostModal.editIdx >= 0 ? '<?= esc(lang('Settings.hosts_modal_edit_title'), 'js') ?>' : '<?= esc(lang('Settings.hosts_modal_add_title'), 'js') ?>'"></span>
     </h3>
     <button type="button" @click="hostModal.open = false" aria-label="<?= esc(lang('Settings.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
      <i class="pi pi-times text-base"></i>
     </button>
    </div>

    <div x-show="hostModal.error" x-cloak class="alert-error text-xs font-semibold">
     <i class="pi pi-exclamation-triangle text-error"></i>
     <span x-text="hostModal.error"></span>
    </div>

    <div class="max-h-[70vh] overflow-y-auto pr-1 space-y-4">
     <!-- Interactive Domain Chips Input -->
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('Settings.hosts_domains')) ?> <span class="text-error">*</span></label>
      <div class="flex flex-wrap gap-1.5" x-show="hostDraft.hosts.length > 0">
       <template x-for="(chip, cIdx) in hostDraft.hosts" :key="chip">
        <span class="badge-primary font-mono inline-flex items-center gap-1.5">
         <span x-text="chip"></span>
         <button type="button" @click="removeDraftHostChip(cIdx)" aria-label="<?= esc(lang('Settings.hosts_delete_btn'), 'attr') ?>" class="hover:text-error cursor-pointer">
          <i class="pi pi-times text-xs"></i>
         </button>
        </span>
       </template>
      </div>
      <div class="flex items-center gap-2">
       <input
        type="text"
        x-model="hostChipInput"
        @keydown.enter.prevent="addDraftHostChip()"
        class="form-control font-mono text-xs flex-1"
        placeholder="<?= esc(lang('Settings.hosts_domain_input_ph'), 'attr') ?>"
       />
       <button type="button" @click="addDraftHostChip()" class="btn-outline-sm shrink-0">
        <i class="pi pi-plus text-xs"></i>
        <span><?= esc(lang('Settings.hosts_domain_add_chip')) ?></span>
       </button>
      </div>
      <div class="flex flex-wrap items-center gap-1.5 text-xs text-muted" x-show="getQuickPresetHosts().length > 0">
       <span><?= esc(lang('Settings.hosts_quick_presets')) ?></span>
       <template x-for="preset in getQuickPresetHosts()" :key="preset">
        <button
         type="button"
         @click="applyQuickPresetHost(preset)"
         class="badge-neutral font-mono hover:border-primary hover:text-primary cursor-pointer transition"
        >
         + <span x-text="preset"></span>
        </button>
       </template>
      </div>
     </div>

     <!-- Label & Site Title -->
     <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.hosts_label')) ?></label>
       <input type="text" x-model="hostDraft.label" maxlength="80" class="form-control text-xs" placeholder="<?= esc(lang('Settings.ph_host_site_title'), 'attr') ?>" />
      </div>
      <div class="space-y-1.5">
       <label class="form-label mb-0"><?= esc(lang('Settings.hosts_site_title')) ?></label>
       <input type="text" x-model="hostDraft.siteTitle" maxlength="120" class="form-control text-xs" placeholder="<?= esc(lang('Settings.hosts_inherit_default'), 'attr') ?>" />
      </div>
     </div>

     <!-- Landing Theme Select -->
     <div class="space-y-1.5">
      <label class="form-label mb-0"><?= esc(lang('Settings.hosts_landing')) ?></label>
      <select x-model="hostDraft.landingTheme" class="form-select text-xs">
       <option value=""><?= esc(lang('Settings.hosts_inherit_default')) ?></option>
       <?php foreach (($landingOptions ?? []) as $opt): ?>
        <option value="<?= esc((string) ($opt['key'] ?? ''), 'attr') ?>"><?= esc((string) ($opt['label'] ?? $opt['key'] ?? '')) ?></option>
       <?php endforeach; ?>
      </select>
     </div>

     <!-- Visual Color Palette Swatches -->
     <div class="space-y-2">
      <label class="form-label mb-0"><?= esc(lang('Settings.hosts_color')) ?></label>
      <div class="flex flex-wrap gap-2">
       <button
        type="button"
        @click="hostDraft.colorTheme = ''"
        :class="hostDraft.colorTheme === '' ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'"
       >
        <i class="pi pi-globe text-xs"></i>
        <span><?= esc(lang('Settings.hosts_inherit_default')) ?></span>
       </button>
       <?php foreach (($colorThemes ?? []) as $ct): ?>
        <?php $ctKey = (string) $ct['key']; ?>
        <button
         type="button"
         @click="hostDraft.colorTheme = '<?= esc($ctKey, 'js') ?>'"
         :class="hostDraft.colorTheme === '<?= esc($ctKey, 'js') ?>' ? 'theme-swatch-btn theme-swatch-btn-active' : 'theme-swatch-btn'"
        >
         <span class="w-3.5 h-3.5 rounded-full shrink-0 <?= esc((string) $ct['swatch'], 'attr') ?>"></span>
         <span><?= esc((string) $ct['label']) ?></span>
        </button>
       <?php endforeach; ?>
      </div>
     </div>

     <!-- Admin Access Toggle & Optional Module Whitelist -->
     <div class="pt-3 border-t border-ld space-y-3">
      <div class="flex items-center justify-between gap-4">
       <span class="text-xs font-bold text-ld cursor-pointer" @click="hostDraft.allowAdmin = !hostDraft.allowAdmin"><?= esc(lang('Settings.hosts_allow_admin')) ?></span>
       <button
        type="button"
        @click="hostDraft.allowAdmin = !hostDraft.allowAdmin"
        aria-label="<?= esc(lang('Settings.hosts_allow_admin'), 'attr') ?>"
        :aria-pressed="hostDraft.allowAdmin ? 'true' : 'false'"
        :class="hostDraft.allowAdmin ? 'bg-primary' : 'bg-bordergray dark:bg-darkgray'"
        class="toggle-track shrink-0"
       >
        <span :class="hostDraft.allowAdmin ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span>
       </button>
      </div>

      <div class="space-y-2">
       <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-bold text-ld"><?= esc(lang('Settings.hosts_allowed_modules')) ?></span>
        <button
         type="button"
         @click="toggleDraftAllModules()"
         :class="hostDraft.allModules ? 'badge-primary cursor-pointer' : 'badge-neutral cursor-pointer'"
        >
         <i :class="hostDraft.allModules ? 'pi pi-check-square text-xs' : 'pi pi-stop text-xs'"></i>
         <span><?= esc(lang('Settings.hosts_all_modules')) ?></span>
        </button>
       </div>
       <div x-show="!hostDraft.allModules" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 pt-1">
        <template x-for="mod in optionalModules" :key="mod.key">
         <button
          type="button"
          @click="toggleDraftModule(mod.key)"
          :class="hostDraft.allowedModules.includes(mod.key) ? 'border-primary bg-lightprimary text-primary font-semibold' : 'border-ld bg-white dark:bg-dark text-ld'"
          class="flex items-center gap-2 px-3 py-2 rounded-md border text-xs text-left transition cursor-pointer"
         >
          <i :class="hostDraft.allowedModules.includes(mod.key) ? 'pi pi-check-square text-primary' : 'pi pi-stop text-muted'"></i>
          <i :class="(mod.icon || 'pi pi-box') + ' text-xs'"></i>
          <span class="truncate" x-text="mod.title"></span>
         </button>
        </template>
       </div>
      </div>
     </div>
    </div>

    <div class="form-actions">
     <button type="button" @click="hostModal.open = false" class="btn-outline">
      <?= esc(lang('Settings.cancel_btn')) ?>
     </button>
     <button type="button" @click="submitHostModal()" :disabled="isSavingHosts" class="btn disabled:opacity-50">
      <i :class="isSavingHosts ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
      <span x-text="isSavingHosts ? '<?= esc(lang('Settings.hosts_saving_btn'), 'js') ?>' : '<?= esc(lang('Settings.save_btn'), 'js') ?>'"><?= esc(lang('Settings.save_btn')) ?></span>
     </button>
    </div>
   </div>
  </div>
 </template>

 <!-- Sudo Mode Confirmation Modal for Host Profiles -->
 <template x-teleport="body">
  <div
   x-show="hostSudoModalOpen"
   x-cloak
   @click.self="hostSudoModalOpen = false"
   @keydown.escape.window="hostSudoModalOpen = false"
   role="dialog"
   aria-modal="true"
   class="modal-backdrop"
  >
   <div class="modal-card max-w-md p-6 space-y-4">
    <div class="flex items-start justify-between gap-3">
     <div class="flex items-center gap-3">
      <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
      <div>
       <h3 class="text-base font-bold text-ld"><?= esc(lang('Settings.hosts_sudo_title')) ?></h3>
       <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.hosts_sudo_desc')) ?></p>
      </div>
     </div>
     <button type="button" @click="hostSudoModalOpen = false" aria-label="<?= esc(lang('Settings.cancel_btn'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
      <i class="pi pi-times text-base"></i>
     </button>
    </div>
    <div @keydown.enter.prevent="submitHostSudo()" class="space-y-4">
     <div>
      <label for="settings-hosts-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
      <input id="settings-hosts-sudo-pwd" type="password" maxlength="72" x-model="hostSudoPassword" autocomplete="current-password" class="form-control text-sm">
      <p x-show="hostSudoError !== ''" x-cloak class="form-error mt-1" x-text="hostSudoError"></p>
     </div>
     <div class="form-actions">
      <button type="button" @click="hostSudoModalOpen = false" class="btn-outline">
       <span><?= esc(lang('Settings.cancel_btn')) ?></span>
      </button>
      <button type="button" @click="submitHostSudo()" :disabled="isSavingHosts" class="btn">
       <i class="pi pi-check text-xs"></i>
       <span><?= esc(lang('Settings.sec_policy.sudo_confirm_btn')) ?></span>
      </button>
     </div>
    </div>
   </div>
  </div>
 </template>

 <!-- Delete Host Profile Confirmation Modal -->
 <template x-teleport="body">
  <div
   x-show="hostDeleteModal.open"
   x-cloak
   @click.self="hostDeleteModal.open = false"
   @keydown.escape.window="hostDeleteModal.open = false"
   role="dialog"
   aria-modal="true"
   class="modal-backdrop"
  >
   <div class="modal-card max-w-md w-full p-6 space-y-5">
    <div class="flex items-start gap-4">
     <div class="section-icon-box-error w-11 h-11 text-lg shrink-0">
      <i class="pi pi-exclamation-triangle"></i>
     </div>
     <div>
      <h3 class="section-title"><?= esc(lang('Settings.hosts_delete_title')) ?></h3>
      <p class="text-xs font-bold text-ld mt-1" x-text="hostDeleteModal.label"></p>
      <p class="text-xs text-muted mt-1 leading-relaxed"><?= esc(lang('Settings.hosts_delete_confirm')) ?></p>
     </div>
    </div>
    <div class="form-actions">
     <button type="button" @click="hostDeleteModal.open = false" class="btn-outline">
      <?= esc(lang('Settings.cancel_btn')) ?>
     </button>
     <button type="button" @click="confirmDeleteHostProfile()" :disabled="isSavingHosts" class="btn-error disabled:opacity-50">
      <i :class="isSavingHosts ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-trash text-xs'"></i>
      <span><?= esc(lang('Settings.hosts_delete_btn')) ?></span>
     </button>
    </div>
   </div>
  </div>
 </template>
</div>
