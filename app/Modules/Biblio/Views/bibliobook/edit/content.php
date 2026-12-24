<?php
/**
 * Book Edit Vue 3 SSR Bridge (`bibliobook/edit/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliobook\edit\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioBookEdit.vue`
 *
 * @var \CodeIgniter\View\View              $this
 * @var \Modules\Biblio\Entities\BiblioBook $book
 * @var array<string, mixed>|null           $vueBook
 * @var list<array<string, mixed>>          $vueCategories
 * @var list<array<string, mixed>>          $vueAuthors
 * @var bool|null                           $canCreateAuthor
 * @var bool|null                           $canCreateCategory
 */
$resolvedBookId = isset($book) ? (int) ($book->id ?? 0) : 0;
$vuePerms       = [
    'canCreateAuthor'   => (bool) ($canCreateAuthor ?? false),
    'canCreateCategory' => (bool) ($canCreateCategory ?? false),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliobook';
    window.vuePage = 'edit';
    window.itemId = <?= (int) $resolvedBookId ?>;
    window.vueBook = <?= json_encode($vueBook ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueCategories = <?= json_encode($vueCategories ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vueAuthors = <?= json_encode($vueAuthors ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode($vuePerms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
</script>
