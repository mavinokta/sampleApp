<?php
/**
 * Author List Vue 3 SSR Bridge (`biblioauthor/list/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\biblioauthor\list\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioAuthorList.vue`
 *
 * @var \CodeIgniter\View\View            $this
 * @var list<\Modules\Biblio\Entities\BiblioAuthor> $authors
 * @var object                            $dataoption
 * @var bool|null                         $canBookAccess
 * @var bool|null                         $canAction
 */
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'biblioauthor';
    window.vuePage = 'list';
    window.vueData = <?= json_encode($authors ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueFlash = <?= json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.totalRecords = <?= (int) ($dataoption->authorTotal ?? count($authors ?? [])) ?>;
    window.limit = <?= (int) ($dataoption->authorLimit ?? 10) ?>;
    window.vuePermissions = <?= json_encode(['canBookAccess' => (bool) ($canBookAccess ?? false), 'canAction' => (bool) ($canAction ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
