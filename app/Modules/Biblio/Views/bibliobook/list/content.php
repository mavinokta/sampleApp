<?php
/**
 * Book List Vue 3 SSR Bridge (`bibliobook/list/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliobook\list\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioBookList.vue`
 *
 * @var \CodeIgniter\View\View                      $this
 * @var list<array<string, mixed>>|null             $vueBooks
 * @var list<\Modules\Biblio\Entities\BiblioBook>   $books
 * @var list<array<string, mixed>>                  $vueCategories
 * @var list<array<string, mixed>>                  $vueAuthors
 * @var object|null                                 $dataoption
 * @var bool|null                                   $canView
 * @var bool|null                                   $canAction
 */
$flashSuccess = session()->getFlashdata('success');
$flashError   = session()->getFlashdata('error');
$flashPayload = $flashSuccess
    ? ['status' => 'success', 'message' => $flashSuccess]
    : ($flashError ? ['status' => 'error', 'message' => $flashError] : null);
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliobook';
    window.vuePage = 'list';
    window.vueData = <?= json_encode($vueBooks ?? $books ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueCategories = <?= json_encode($vueCategories ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueAuthors = <?= json_encode($vueAuthors ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueFlash = <?= json_encode($flashPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.totalRecords = <?= (int) ($dataoption->bookTotal ?? count($books ?? [])) ?>;
    window.limit = <?= (int) ($dataoption->bookLimit ?? 10) ?>;
    window.vuePermissions = <?= json_encode(['canView' => (bool) ($canView ?? false), 'canAction' => (bool) ($canAction ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
