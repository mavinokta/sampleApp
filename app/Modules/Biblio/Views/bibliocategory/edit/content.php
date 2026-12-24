<?php
/**
 * Category Edit Vue 3 SSR Bridge (`bibliocategory/edit/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliocategory\edit\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioCategoryEdit.vue`
 *
 * @var \CodeIgniter\View\View                  $this
 * @var \Modules\Biblio\Entities\BiblioCategory $category
 * @var array<string, mixed>|null               $vueRecord
 * @var list<array<string, mixed>>              $activityLogs
 * @var bool|null                               $canBookAccess
 */
$resolvedCategoryId = isset($category) ? (int) ($category->id ?? 0) : 0;
$vuePerms           = [
    'canBookAccess' => (bool) ($canBookAccess ?? false),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliocategory';
    window.vuePage = 'edit';
    window.itemId = <?= (int) $resolvedCategoryId ?>;
    window.vueRecord = <?= json_encode($vueRecord ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueActivityLogs = <?= json_encode($activityLogs ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode($vuePerms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
