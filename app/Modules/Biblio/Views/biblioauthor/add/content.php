<?php
/**
 * Author Add Vue 3 SSR Bridge (`biblioauthor/add/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\biblioauthor\add\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioAuthorAdd.vue`
 *
 * @var \CodeIgniter\View\View $this
 * @var bool|null                $canBookAccess
 */
$vuePerms = [
    'canBookAccess' => (bool) ($canBookAccess ?? false),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'biblioauthor';
    window.vuePage = 'add';
    window.vuePermissions = <?= json_encode($vuePerms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
