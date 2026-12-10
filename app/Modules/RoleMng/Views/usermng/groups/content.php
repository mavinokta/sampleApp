<?php
/**
 * RoleMng — Vue 3 SSR Bridge (`usermng/groups/content.php`)
 *
 * - Included By : `app/Modules/RoleMng/Views/usermng/groups/index.php` (when `$currentEngine === 'vue'`)
 * - Hydrates    : `app/Modules/RoleMng/Frontend/views/UserMngGroups.vue`
 *
 * @var \CodeIgniter\View\View           $this
 * @var list<array<string, mixed>>|null  $groups
 * @var array<string, mixed>|null        $permissionGroups
 * @var array<string, list<string>>|null $groupMatrix
 * @var array<string, mixed>|null        $categoryMeta
 * @var array<string, mixed>|null        $directPermissions
 * @var int|null                         $uniqueAssignedUsers
 * @var bool|null                        $canManageRoles
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperAdmin
 * @var int|null                         $currentUserId
 * @var list<array<string, mixed>>|null  $auditHistory
 */
$jsonFlags   = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$csrfPayload = [
    'tokenName'  => csrf_token(),
    'headerName' => config('Security')->headerName ?? 'X-CSRF-TOKEN',
    'hash'       => csrf_hash(),
];
?>
<script>
    window.vueModule = 'rolemng';
    window.vuePage = 'list';
    window.vueComponent = 'UserMngGroups';
    window.rolemngCsrf = <?= json_encode($csrfPayload, $jsonFlags) ?>;
    window.usermngCsrf = window.rolemngCsrf;
    window.vueData = {
        groups: <?= json_encode(array_values($groups ?? []), $jsonFlags) ?>,
        permissionGroups: <?= json_encode($permissionGroups ?? [], $jsonFlags) ?>,
        groupMatrix: <?= json_encode($groupMatrix ?? [], $jsonFlags) ?>,
        categoryMeta: <?= json_encode($categoryMeta ?? [], $jsonFlags) ?>,
        directPermissions: <?= json_encode($directPermissions ?? ['users' => [], 'summary' => ['user_count' => 0, 'assignment_count' => 0, 'redundant_count' => 0]], $jsonFlags) ?>,
        uniqueAssignedUsers: <?= json_encode((int) ($uniqueAssignedUsers ?? 0)) ?>,
        canManageRoles: <?= json_encode((bool) ($canManageRoles ?? false)) ?>,
        canViewDetails: <?= json_encode((bool) ($canViewDetails ?? false)) ?>,
        isSuperAdmin: <?= json_encode((bool) ($isSuperAdmin ?? false)) ?>,
        currentUserId: <?= json_encode((int) ($currentUserId ?? 0)) ?>,
        auditHistory: <?= json_encode(array_values($auditHistory ?? []), $jsonFlags) ?>
    };
</script>
