<?php
/**
 * Book Detail Vue 3 SSR Bridge (`bibliobook/show/content.php`)
 *
 * - Included By : `Modules\Biblio\Views\bibliobook\show\index` when `frontend_engine === 'vue'`
 * - Hydrates    : `app/Modules/Biblio/Frontend/views/BiblioBookShow.vue`
 *
 * @var \CodeIgniter\View\View              $this
 * @var \Modules\Biblio\Entities\BiblioBook $book
 * @var array<string, mixed>|null           $vueBook
 * @var bool|null                           $canAction
 */
$resolvedBookId = isset($book) ? (int) ($book->id ?? 0) : 0;
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'bibliobook';
    window.vuePage = 'show';
    window.itemId = <?= (int) $resolvedBookId ?>;
    window.vueBook = <?= json_encode($vueBook ?? null, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.vuePermissions = <?= json_encode(['canAction' => (bool) ($canAction ?? false)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
