<?php
/**
 * ModuleMng — Audit History Timeline Tab (`modulemng/audit_tab.php`)
 *
 * Included By: `Modules\ModuleMng\Views\modulemng\index` (`?tab=audit`)
 * Dual-Engine Parity -> `Modules\ModuleMng\Frontend\views\ModuleMngAuditPanel.vue`.
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null              $canViewDetails
 * @var bool|null              $canAccessAuditMng
 */
$canViewDetails    = ! isset($canViewDetails) || ! empty($canViewDetails);
$canAccessAuditMng = ! empty($canAccessAuditMng);
?>
<?php if ($canViewDetails): ?>
 <!-- TAB: MODULE MANAGER AUDIT HISTORY -->
 <div x-show="activeTab === 'audit' && canViewDetails" x-cloak class="space-y-6">
  <div class="card card-body p-6 space-y-5">
   <div class="page-header gap-2 pb-4 border-b border-ld">
    <div class="flex items-center gap-3">
     <div class="section-icon-box">
      <i class="pi pi-history text-base"></i>
     </div>
     <div>
      <h2 class="text-sm font-bold text-ld"><?= esc(lang('ModuleMng.audit_title')) ?></h2>
      <p class="text-xs text-muted mt-0.5"><?= esc(lang('ModuleMng.audit_subtitle')) ?></p>
     </div>
    </div>
    <?php if ($canAccessAuditMng): ?>
     <a href="<?= esc(site_url('/auditmng'), 'attr') ?>" class="btn-outline-sm shrink-0">
      <i class="pi pi-shield text-xs"></i>
      <span><?= esc(lang('ModuleMng.open_audit_center')) ?></span>
     </a>
    <?php endif; ?>
   </div>

   <div x-show="!auditHistory || auditHistory.length === 0" class="empty-state">
    <i class="pi pi-history text-2xl text-muted mb-2"></i>
    <p class="text-xs text-muted"><?= esc(lang('ModuleMng.audit_empty')) ?></p>
   </div>

   <div x-show="auditHistory && auditHistory.length > 0" class="timeline-list">
    <template x-for="(log, lIdx) in auditHistory" :key="log.id || lIdx">
     <div class="timeline-card">
      <div class="flex flex-wrap items-center justify-between gap-2">
       <div class="flex items-center gap-2 flex-wrap">
        <span :class="auditBadgeClass(log.action)" x-text="String(log.action || 'update').toUpperCase()"></span>
        <span class="text-xs font-semibold text-ld" x-text="log.username || '<?= esc(lang('ModuleMng.audit_system_user'), 'js') ?>'"></span>
        <span x-show="log.details && log.details.name" class="text-xs text-muted" x-text="log.details?.name || ''"></span>
       </div>
       <span class="text-xs font-mono text-muted" x-text="formatAuditDate(log.created_at)"></span>
      </div>
      <div x-show="log.details && (log.details.moduleKey || log.details.scope || log.details.tabKey)" class="flex flex-wrap items-center gap-2 pt-1 text-xs font-mono text-muted">
       <span x-show="log.details?.moduleKey" class="badge-neutral" x-text="log.details?.moduleKey || ''"></span>
       <span x-show="log.details?.scope" class="badge-secondary" x-text="log.details?.scope || ''"></span>
       <span x-show="log.details?.tabKey" class="badge-primary" x-text="log.details?.tabKey || ''"></span>
      </div>
     </div>
    </template>
   </div>
  </div>
 </div>
<?php endif; ?>
