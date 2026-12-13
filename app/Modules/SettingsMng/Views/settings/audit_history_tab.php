<?php
/**
 * Site Settings — Audit History Timeline Tab (`settings/audit_history_tab.php`)
 *
 * - Included By : `app/Modules/SettingsMng/Views/settings/index.php` (HTML + Alpine.js mode, Tab 6 `audit`)
 * - Dual-Engine Parity -> `Modules\SettingsMng\Frontend\views\SiteSettingsAuditPanel.vue`
 *
 * @var \CodeIgniter\View\View     $this
 * @var list<array<string, mixed>>   $auditHistory
 */
$historyList = is_array($auditHistory ?? null) ? $auditHistory : [];
$badgeMap    = [
    'create'      => 'badge-success',
    'update'      => 'badge-warning',
    'delete'      => 'badge-error',
    'purge'       => 'badge-error',
    'restore'     => 'badge-primary',
    'maintenance'  => 'badge-info',
    'sudo_confirm' => 'badge-info',
    'sudo_failed'  => 'badge-error',
];
?>
<!-- TAB 6: SETTINGS AUDIT HISTORY -->
<div x-show="activeTab === 'audit'" x-cloak class="space-y-6">
 <div class="card card-body p-6 space-y-5">
  <div class="flex items-center gap-3 pb-4 border-b border-ld">
   <div class="section-icon-box">
    <i class="pi pi-history text-base"></i>
   </div>
   <div>
    <h2 class="text-sm font-bold text-ld"><?= esc(lang('Settings.audit_title')) ?></h2>
    <p class="text-xs text-muted mt-0.5"><?= esc(lang('Settings.audit_subtitle')) ?></p>
   </div>
  </div>

  <?php if ($historyList === []): ?>
   <div class="empty-state">
    <i class="pi pi-history text-2xl text-muted mb-2"></i>
    <p class="text-xs text-muted"><?= esc(lang('Settings.audit_empty')) ?></p>
   </div>
  <?php else: ?>
   <div class="timeline-list">
    <?php foreach ($historyList as $log): ?>
     <?php
         $actionRaw   = (string) ($log['action'] ?? 'update');
         $badgeClass  = $badgeMap[$actionRaw] ?? 'badge-neutral';
         $actorName   = (string) ($log['username'] ?? lang('Settings.audit_system_user'));
         $rawDate     = (string) ($log['created_at'] ?? '');
         $parsedTs    = $rawDate !== '' ? strtotime($rawDate) : false;
         $displayDate = $parsedTs !== false ? date('d.m.Y', $parsedTs) : '-';
         $details     = is_array($log['details'] ?? null) ? $log['details'] : [];
         $changes     = is_array($details['changes'] ?? null) ? $details['changes'] : [];
     ?>
     <div class="timeline-card">
      <div class="flex flex-wrap items-center justify-between gap-2">
       <div class="flex items-center gap-2">
        <span class="<?= esc($badgeClass, 'attr') ?>"><?= esc(strtoupper($actionRaw)) ?></span>
        <span class="text-xs font-semibold text-ld"><?= esc($actorName) ?></span>
       </div>
       <span class="text-xs font-mono text-muted"><?= esc($displayDate) ?></span>
      </div>

      <?php if ($changes !== []): ?>
       <div class="space-y-1.5 pt-1">
        <?php foreach ($changes as $field => $diff): ?>
         <?php
             $oldVal = is_array($diff) ? (string) ($diff['oldFormatted'] ?? $diff['old'] ?? '-') : '-';
             $newVal = is_array($diff) ? (string) ($diff['newFormatted'] ?? $diff['new'] ?? '-') : '-';
         ?>
         <div class="diff-row">
          <span class="font-semibold text-ld"><?= esc((string) $field) ?>:</span>
          <span class="line-through text-erroremphasis dark:text-error bg-lighterror dark:bg-darkerror px-1.5 py-0.5 rounded font-mono"><?= esc($oldVal !== '' ? $oldVal : '-') ?></span>
          <i class="pi pi-arrow-right text-xs text-muted"></i>
          <span class="text-successemphasis dark:text-success bg-lightsuccess dark:bg-darksuccess px-1.5 py-0.5 rounded font-mono font-semibold"><?= esc($newVal !== '' ? $newVal : '-') ?></span>
         </div>
        <?php endforeach; ?>
       </div>
      <?php elseif (! empty($details['action_type'])): ?>
       <div class="text-xs text-muted font-mono"><?= esc((string) $details['action_type']) ?></div>
      <?php endif; ?>
     </div>
    <?php endforeach; ?>
   </div>
  <?php endif; ?>
 </div>
</div>
