<?php
/**
 * Activity Logs Vue 3 SSR Bridge (`bibliosystem/logs/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliosystem\logs\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioSystemLogs.vue`
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<\Modules\Biblio\Entities\ActivityLog> $logs
 * @var string                           $selectedModule
 * @var string                           $selectedAction
 * @var string                           $search
 * @var int                              $perPage
 * @var int                              $total
 */
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliosystemlogs';
    window.vuePage = 'list';
    window.vueData = <?= json_encode($logs ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueSelectedModule = <?= json_encode($selectedModule ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueSelectedAction = <?= json_encode($selectedAction ?? '', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueFlash = <?= json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueTotal = <?= (int) ($total ?? 0) ?>;
    window.vuePerPage = <?= (int) ($perPage ?? 10) ?>;
    window.vueSearch = <?= json_encode((string) ($search ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode(['canAutoPurge' => (bool) ($canAutoPurge ?? false), 'canTrash' => (bool) ($canTrash ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
