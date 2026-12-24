<?php
/**
 * Category List Vue 3 SSR Bridge (`bibliocategory/list/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliocategory\list\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioCategoryList.vue`
 *
 * @var \CodeIgniter\View\View              $this
 * @var list<\Modules\Biblio\Entities\BiblioCategory> $categorys
 * @var object                              $dataoption
 * @var bool|null                           $canBookAccess
 * @var bool|null                           $canAction
 */
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliocategory';
    window.vuePage = 'list';
    window.vueData = <?= json_encode($categorys ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueFlash = <?= json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.totalRecords = <?= (int) ($dataoption->categoryTotal ?? count($categorys ?? [])) ?>;
    window.limit = <?= (int) ($dataoption->categoryLimit ?? 10) ?>;
    window.vuePermissions = <?= json_encode(['canBookAccess' => (bool) ($canBookAccess ?? false), 'canAction' => (bool) ($canAction ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
