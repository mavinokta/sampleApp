<?php
/**
 * UserMng — Vue 3 SSR Bridge (`usermng/add/content.php`)
 *
 * - Included By : `app/Modules/UserMng/Views/usermng/add/index.php` (when `$currentEngine === 'vue'`)
 * - Hydrates    : `app/Modules/UserMng/Frontend/views/UserMngAdd.vue`
 *
 * @var \CodeIgniter\View\View    $this
 * @var array<string, mixed>|null $groups
 * @var string|null               $csrfHeaderName
 */
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$firstGroupKey = (is_array($groups ?? null) && $groups !== []) ? (string) array_key_first($groups) : 'user';
$flashError = session()->getFlashdata('error');
$flashErrors = session()->getFlashdata('errors');
if (empty($flashError) && !empty($flashErrors) && is_array($flashErrors)) {
    $flashError = implode(' ', $flashErrors);
}
$flashSuccess = session()->getFlashdata('status') ?? session()->getFlashdata('success');
if (session()->getFlashdata('message') === 'addsuccess' && empty($flashSuccess)) {
    $flashSuccess = lang('UserMng.addmodul.create_success');
}
$oldInput = [
    'first_name' => old('first_name', ''),
    'last_name'  => old('last_name', ''),
    'username'         => old('username', ''),
    'email'            => old('email', ''),
    'group'            => old('group', $firstGroupKey),
    'active'           => old('active', '1'),
];
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'usermng';
    window.vuePage = 'add';
    window.usermngCsrf = {
        tokenName: <?= json_encode(csrf_token(), $jsonFlags) ?>,
        hash: <?= json_encode(csrf_hash(), $jsonFlags) ?>,
        headerName: <?= json_encode((string) ($csrfHeaderName ?? 'X-CSRF-TOKEN'), $jsonFlags) ?>
    };
    window.vueGroups = <?= json_encode($groups ?? [], $jsonFlags) ?>;
    window.vueFlash = {
        error: <?= json_encode($flashError ?? '', $jsonFlags) ?>,
        success: <?= json_encode($flashSuccess ?? '', $jsonFlags) ?>
    };
    window.vueOld = <?= json_encode($oldInput, $jsonFlags) ?>;
</script>
