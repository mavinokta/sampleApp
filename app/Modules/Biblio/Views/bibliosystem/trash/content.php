<?php
/**
 * Recycle Bin Vue 3 SSR Bridge (`bibliosystem/trash/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliosystem\trash\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioSystemTrash.vue`
 *
 * @var \CodeIgniter\View\View                                                                                                     $this
 * @var list<\Modules\Biblio\Entities\BiblioBook|\Modules\Biblio\Entities\BiblioAuthor|\Modules\Biblio\Entities\BiblioCategory> $records
 * @var string                                                                                                                     $currentModule
 * @var array{books: int, authors: int, categories: int}                                                                           $trashCounts
 * @var string                                                                                                                     $search
 * @var int                                                                                                                        $perPage
 * @var int                                                                                                                        $total
 */
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliosystemtrash';
    window.vuePage = 'list';
    window.vueData = <?= json_encode($records ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueCurrentModule = <?= json_encode($currentModule ?? 'books', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueTrashCounts = <?= json_encode($trashCounts ?? ['books' => 0, 'authors' => 0, 'categories' => 0], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueFlash = <?= json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueTotal = <?= (int) ($total ?? 0) ?>;
    window.vuePerPage = <?= (int) ($perPage ?? 10) ?>;
    window.vueSearch = <?= json_encode((string) ($search ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode(['canAutoPurge' => (bool) ($canAutoPurge ?? false), 'canViewLogs' => (bool) ($canViewLogs ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
