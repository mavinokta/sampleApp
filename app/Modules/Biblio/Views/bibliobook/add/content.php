<?php
/**
 * Book Add Vue 3 SSR Bridge (`bibliobook/add/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliobook\add\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioBookAdd.vue`
 *
 * @var \CodeIgniter\View\View     $this
 * @var list<array<string, mixed>> $vueCategories
 * @var list<array<string, mixed>> $vueAuthors
 * @var bool|null                  $canCreateAuthor
 * @var bool|null                  $canCreateCategory
 */
$vuePerms = [
    'canCreateAuthor'   => (bool) ($canCreateAuthor ?? false),
    'canCreateCategory' => (bool) ($canCreateCategory ?? false),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliobook';
    window.vuePage = 'add';
    window.vueCategories = <?= json_encode($vueCategories ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueAuthors = <?= json_encode($vueAuthors ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode($vuePerms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
