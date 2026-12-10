<?php
/**
 * UserMng — Vue 3 SSR Bridge (`usermng/list/content.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\list\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\UserMng` Vue 3 SPA component
 *
 * @var \CodeIgniter\View\View              $this
 * @var list<object|array<string, mixed>>|null $users
 * @var list<array<string, mixed>>|null       $groups
 * @var array<string, int>|null               $summary
 * @var bool|null                             $canAction
 * @var bool|null                             $canView
 * @var bool|null                             $canRoles
 * @var bool|null                             $canManageRoles
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$secConfig = config('Security');
$csrfData  = [
    'tokenName'  => csrf_token(),
    'headerName' => $secConfig->headerName ?? 'X-CSRF-TOKEN',
    'hash'       => csrf_hash(),
];
$permData = [
    'canAction'      => (bool) ($canAction ?? false),
    'canView'        => (bool) ($canView ?? false),
    'canRoles'       => (bool) ($canRoles ?? false),
    'canManageRoles' => (bool) ($canManageRoles ?? false),
];
?>
<script>
    window.vueModule = 'usermng';
    window.vuePage = 'list';
    window.usermngCsrf = <?= json_encode($csrfData, $jsonFlags) ?>;
    window.vueData = <?= json_encode($users ?? [], $jsonFlags) ?>;
    window.vueGroups = <?= json_encode($groups ?? [], $jsonFlags) ?>;
    window.vueSummary = <?= json_encode($summary ?? null, $jsonFlags) ?>;
    window.vuePerms = <?= json_encode($permData, $jsonFlags) ?>;
</script>
