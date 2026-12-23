<?php
/**
 * UserMng — Vue 3 SSR Bridge (`usermng/list/content.php`)
 *
 * - Included By : `Modules\UserMng\Views\usermng\list\index` (`frontend_engine === 'vue'`)
 * - Hydrates    : `Modules\UserMng` Vue 3 SPA component (`UserMngList.vue`)
 *
 * @var \CodeIgniter\View\View                 $this
 * @var list<object|array<string, mixed>>|null $users
 * @var list<array<string, mixed>>|null        $groups
 * @var array<string, int>|null                $summary
 * @var bool|null                              $canAction
 * @var bool|null                              $canView
 * @var bool|null                              $canRoles
 * @var bool|null                              $canManageRoles
 * @var string|null                            $csrfHeaderName
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$csrfData  = [
    'tokenName'  => csrf_token(),
    'headerName' => (string) ($csrfHeaderName ?? 'X-CSRF-TOKEN'),
    'hash'       => csrf_hash(),
];
$permData = [
    'canAction'      => (bool) ($canAction ?? false),
    'canView'        => (bool) ($canView ?? false),
    'canRoles'       => (bool) ($canRoles ?? false),
    'canManageRoles' => (bool) ($canManageRoles ?? false),
];
$flashSuccess = (string) (session()->getFlashdata('status') ?? session()->getFlashdata('success') ?? '');
if ($flashSuccess === '' && session()->getFlashdata('message') === 'addsuccess') {
    $flashSuccess = lang('UserMng.addmodul.create_success');
}
$flashError  = (string) (session()->getFlashdata('error') ?? '');
$flashErrors = session()->getFlashdata('errors');
if ($flashError === '' && is_array($flashErrors) && $flashErrors !== []) {
    $flashError = implode(' ', $flashErrors);
}
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'usermng';
    window.vuePage = 'list';
    window.usermngCsrf = <?= json_encode($csrfData, $jsonFlags) ?>;
    window.vueData = <?= json_encode($users ?? [], $jsonFlags) ?>;
    window.vueGroups = <?= json_encode($groups ?? [], $jsonFlags) ?>;
    window.vueSummary = <?= json_encode($summary ?? null, $jsonFlags) ?>;
    window.vuePerms = <?= json_encode($permData, $jsonFlags) ?>;
    window.vueFlash = {
        success: <?= json_encode($flashSuccess, $jsonFlags) ?>,
        error: <?= json_encode($flashError, $jsonFlags) ?>
    };
</script>
