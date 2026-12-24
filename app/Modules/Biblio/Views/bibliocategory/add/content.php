<?php
/**
 * Category Add Vue 3 SSR Bridge (`bibliocategory/add/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliocategory\add\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioCategoryAdd.vue`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null                $canBookAccess
 */
$vuePerms = [
    'canBookAccess' => (bool) ($canBookAccess ?? false),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliocategory';
    window.vuePage = 'add';
    window.vuePermissions = <?= json_encode($vuePerms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
