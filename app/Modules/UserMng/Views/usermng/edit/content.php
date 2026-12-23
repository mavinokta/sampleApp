<?php
/**
 * UserMng — Vue 3 SSR Bridge (`usermng/edit/content.php`)
 *
 * - Included By : `app/Modules/UserMng/Views/usermng/edit/index.php` (when `$currentEngine === 'vue'`)
 * - Hydrates    : `app/Modules/UserMng/Frontend/views/UserMngEdit.vue`
 *
 * @var \CodeIgniter\View\View            $this
 * @var string|null                       $activeTab
 * @var object|null                       $user
 * @var object|null                       $profile
 * @var array<string, mixed>|null         $yxlOptions
 * @var list<array<string, mixed>>|null   $allCountries
 * @var list<array<string, mixed>>|null   $phoneCodes
 * @var array<string, mixed>|object|null  $groups
 * @var list<array<string, mixed>>|null   $cities
 * @var array<string, mixed>|object|null  $shieldAllGroups
 * @var list<string>|null                 $shieldUserGroups
 * @var array<string, mixed>|object|null  $shieldPermissionGroups
 * @var list<array<string, mixed>>|null   $shieldUserPermissions
 * @var array<string, mixed>|object|null  $shieldMatrix
 * @var array<string, mixed>|object|null  $shieldCategoryMeta
 * @var list<array<string, mixed>>|null   $moduleProfileTabs
 * @var list<array<string, mixed>>|null   $auditHistory
 * @var bool|null                         $canEditUser
 * @var string|null                       $csrfHeaderName
 */
$jsonFlags    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$flashSuccess = (string) (session()->getFlashdata('status') ?? session()->getFlashdata('success') ?? '');
$flashError   = (string) (session()->getFlashdata('error') ?? '');
$flashErrors  = session()->getFlashdata('errors');
if ($flashError === '' && is_array($flashErrors) && $flashErrors !== []) {
    $flashError = implode(' ', $flashErrors);
}
?>
<script <?= csp_script_nonce() ?>>
    window.vueModule = 'usermng';
    window.vuePage = 'edit';
    window.usermngCsrf = {
        tokenName: <?= json_encode(csrf_token(), $jsonFlags) ?>,
        hash: <?= json_encode(csrf_hash(), $jsonFlags) ?>,
        headerName: <?= json_encode((string) ($csrfHeaderName ?? 'X-CSRF-TOKEN'), $jsonFlags) ?>
    };
    window.vueFlash = {
        success: <?= json_encode($flashSuccess, $jsonFlags) ?>,
        error: <?= json_encode($flashError, $jsonFlags) ?>
    };
    window.vueActiveTab = <?= json_encode($activeTab ?? '', $jsonFlags) ?>;
    window.vueData = {
        activeTab: <?= json_encode($activeTab ?? '', $jsonFlags) ?>,
        user: <?= json_encode($user ?? [], $jsonFlags) ?>,
        profile: <?= json_encode($profile ?? [], $jsonFlags) ?>,
        yxlOptions: <?= json_encode($yxlOptions ?? [], $jsonFlags) ?>,
        allCountries: <?= json_encode($allCountries ?? [], $jsonFlags) ?>,
        phoneCodes: <?= json_encode($phoneCodes ?? [], $jsonFlags) ?>,
        groups: <?= json_encode($groups ?? [], $jsonFlags) ?>,
        cities: <?= json_encode($cities ?? [], $jsonFlags) ?>,
        shieldAllGroups: <?= json_encode($shieldAllGroups ?? [], $jsonFlags) ?>,
        shieldUserGroups: <?= json_encode($shieldUserGroups ?? [], $jsonFlags) ?>,
        shieldPermissionGroups: <?= json_encode($shieldPermissionGroups ?? [], $jsonFlags) ?>,
        shieldUserPermissions: <?= json_encode($shieldUserPermissions ?? [], $jsonFlags) ?>,
        shieldMatrix: <?= json_encode($shieldMatrix ?? [], $jsonFlags) ?>,
        shieldCategoryMeta: <?= json_encode($shieldCategoryMeta ?? [], $jsonFlags) ?>,
        moduleProfileTabs: <?= json_encode($moduleProfileTabs ?? [], $jsonFlags) ?>,
        auditHistory: <?= json_encode($auditHistory ?? [], $jsonFlags) ?>,
        canEditUser: <?= json_encode((bool) ($canEditUser ?? false), $jsonFlags) ?>
    };
</script>
