<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>

<?= $this->section('title') ?><?= esc(lang('UserMng.module_name')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
/**
 * ============================================================================
 * UserMng — User Edit View (`usermng/edit/index.php`)
 * ============================================================================
 * - Called By : `Modules\UserMng\Controllers\UserMngProfileController::index()`
 * - Vue Mode  : Includes `Modules\UserMng\Views\usermng\edit\content` (`UserMngEdit.vue`)
 * - HTML Mode : Renders the 5-tab User Edit form and includes `usermng/edit/script`.
 *
 * @var \CodeIgniter\View\View           $this
 * @var string|null                      $frontendEngine
 * @var string                           $viewFolder
 * @var string                           $subViewFolder
 * @var object                           $user
 * @var object|null                      $profile
 * @var list<string>|null                $shieldUserGroups
 * @var list<array<string, mixed>>|null  $shieldUserPermissions
 * @var array<string, mixed>|object|null $groups
 * @var array<string, mixed>|object|null $shieldAllGroups
 * @var array<string, mixed>|object|null $shieldPermissionGroups
 * @var array<string, mixed>|object|null $shieldMatrix
 * @var array<string, mixed>|object|null $shieldCategoryMeta
 * @var list<array<string, mixed>>|null  $moduleProfileTabs
 * @var list<array<string, mixed>>|null  $phoneCodes
 * @var list<array<string, mixed>>|null  $allCountries
 * @var list<array<string, mixed>>|null  $cities
 * @var list<array<string, mixed>>|null  $auditHistory
 * @var array<string, mixed>|null        $yxlOptions
 * @var string|null                      $activeTab
 * @var string|null                      $siteTitle
 * @var bool|null                        $canEditUser
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
 <?= $this->include("Modules\\UserMng\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
 <?php
 $jsonFlags      = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
 $uId            = (int) ($user->id ?? 0);
 $uIsSelf        = ! empty($user->is_self) || ($uId > 0 && $uId === (int) (auth()->id() ?? 0));
 $isReadOnly     = isset($canEditUser) ? ! (bool) $canEditUser : ! empty($user->is_readonly);
 $canManagePerms = ! $isReadOnly && (! isset($user->can_manage_permissions) || (bool) $user->can_manage_permissions);
 $uName        = (string) ($user->username ?? '');
 $uEmail       = (string) ($user->email ?? '');
 $uActive      = ! empty($user->active) ? 1 : 0;
 $fName        = (string) ($profile->first_name ?? '');
 $lName        = (string) ($profile->last_name ?? '');
 $fullName     = trim("{$fName} {$lName}") ?: $uName;
 $firstInit    = mb_substr($fName !== '' ? $fName : $uName, 0, 1, 'UTF-8');
 $lastInit     = mb_substr($lName, 0, 1, 'UTF-8');
 $userInitials = mb_strtoupper($firstInit . $lastInit, 'UTF-8');
 $pPhone       = (string) ($profile->phone ?? '');
 $pGender      = (string) ($profile->gender ?? '');
 $pAge         = (string) ($profile->age ?? '');
 $pCountry     = (string) ($profile->country ?? '');
 $pCity        = (string) ($profile->city ?? '');
 $pNationality = (string) ($profile->nationality ?? '');
 $pPhoneCode   = (string) ($profile->phone_country_code ?? '');
 $pNotes       = (string) ($profile->notes ?? '');
 $pUpdatedAt   = (string) ($profile->updated_at ?? '');
 $pImg         = $profile->profileThumbUrl ?? $profile->profileImageUrl ?? (! empty($profile->image) ? base_url('uploads/profile/' . $profile->image) : null);

 $normalizedDirectPerms = [];
 foreach ((array) ($shieldUserPermissions ?? []) as $permItem) {
     if (is_string($permItem) && $permItem !== '') {
         $normalizedDirectPerms[] = $permItem;
     } elseif (is_array($permItem) && ! empty($permItem['permission'])) {
         $normalizedDirectPerms[] = (string) $permItem['permission'];
     }
 }

 $alpinePayload = [
     'userActive'       => (bool) $uActive,
     'userGroups'       => array_values($shieldUserGroups ?? []),
     'userPermissions'  => array_values(array_unique($normalizedDirectPerms)),
     'allGroups'        => $groups ?? ($shieldAllGroups ?? (object) []),
     'shieldAllGroups'  => $shieldAllGroups ?? (object) [],
     'permissionGroups' => $shieldPermissionGroups ?? (object) [],
     'shieldMatrix'     => $shieldMatrix ?? (object) [],
     'categoryMeta'     => $shieldCategoryMeta ?? (object) [],
 ];

 $navTabs = [['key' => 'profile', 'icon' => 'pi pi-user', 'label' => lang('UserMng.tab.profile')]];
 foreach (($moduleProfileTabs ?? []) as $mTab) {
     $navTabs[] = ['key' => (string) ($mTab['key'] ?? ''), 'icon' => (string) ($mTab['icon'] ?? 'pi pi-box'), 'label' => (string) ($mTab['title'] ?? '')];
 }
 $navTabs[] = ['key' => 'notes',       'icon' => 'pi pi-file-edit', 'label' => lang('UserMng.tab.notes')];
 $navTabs[] = ['key' => 'security',    'icon' => 'pi pi-lock',      'label' => lang('UserMng.tab.security')];
 if ($canManagePerms) {
     $navTabs[] = ['key' => 'permissions', 'icon' => 'pi pi-shield', 'label' => lang('UserMng.permission_title')];
 }
 ?>
 <div class="py-4 space-y-6 text-ld select-text" x-data="userEditState" data-payload="<?= esc((string) json_encode($alpinePayload, $jsonFlags), 'attr') ?>">
  <?php
  $flashAlerts = [
      'success' => ['cls' => 'alert-success', 'icon' => 'pi pi-check-circle'],
      'error'   => ['cls' => 'alert-error', 'icon' => 'pi pi-exclamation-triangle'],
  ];
  foreach ($flashAlerts as $fKey => $fMeta):
      if (session()->getFlashdata($fKey)):
  ?>
   <div x-data="{ show: true }" x-show="show" class="<?= esc($fMeta['cls'], 'attr') ?> justify-between text-xs font-medium">
    <div class="flex items-center gap-2"><i class="<?= esc($fMeta['icon'], 'attr') ?> text-lg"></i><span><?= esc(session()->getFlashdata($fKey)) ?></span></div>
    <button type="button" @click="show = false" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
   </div>
  <?php
      endif;
  endforeach;
  ?>
  <?php if (session()->getFlashdata('errors')): ?>
   <div x-data="{ show: true }" x-show="show" class="alert-error flex-col items-start gap-1 text-xs">
    <div class="w-full flex items-center justify-between font-semibold">
     <div class="flex items-center gap-2"><i class="pi pi-exclamation-circle text-base"></i><span><?= esc(lang('App.status.error')) ?></span></div>
     <button type="button" @click="show = false" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
    </div>
    <ul class="list-disc list-inside pl-6 space-y-0.5">
     <?php foreach ((array) session()->getFlashdata('errors') as $errItem): ?>
      <li><?= esc($errItem) ?></li>
     <?php endforeach; ?>
    </ul>
   </div>
  <?php endif; ?>
  <div x-show="ajaxSuccess" x-cloak class="alert-success justify-between text-xs font-medium">
   <div class="flex items-center gap-2"><i class="pi pi-check-circle text-lg"></i><span x-text="ajaxSuccess"></span></div>
   <button type="button" @click="ajaxSuccess = ''" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
  </div>
  <div x-show="ajaxError" x-cloak class="alert-error justify-between text-xs font-medium">
   <div class="flex items-center gap-2"><i class="pi pi-exclamation-triangle text-lg"></i><span x-text="ajaxError"></span></div>
   <button type="button" @click="ajaxError = ''" class="text-muted hover:text-ld cursor-pointer" aria-label="<?= esc(lang('UserMng.camera.close'), 'attr') ?>"><i class="pi pi-times text-xs"></i></button>
  </div>
  <?php if ($isReadOnly): ?>
   <div class="alert-info text-xs font-medium"><i class="pi pi-eye text-base"></i><span><?= esc(lang('UserMng.readonly_notice')) ?></span></div>
  <?php endif; ?>

  <!-- Page Header & Breadcrumb -->
  <div class="page-header">
   <div>
    <h1 class="page-title">
     <div class="section-icon-box"><i class="pi <?= $isReadOnly ? 'pi-eye' : 'pi-user-edit' ?> text-base"></i></div>
     <span><?= esc($isReadOnly ? lang('UserMng.view_user_details') : lang('UserMng.edit_user')) ?></span>
    </h1>
    <nav class="mt-1">
     <ol class="breadcrumb">
      <li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li>
      <li class="text-muted">/</li>
      <li><a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('UserMng.module_name')) ?></a></li>
      <li class="text-muted">/</li>
      <li class="text-ld font-medium truncate max-w-50"><?= esc($uName) ?></li>
     </ol>
    </nav>
   </div>
   <div class="flex items-center gap-2">
    <a href="<?= esc(site_url('/usermng'), 'attr') ?>" class="btn-outline"><i class="pi pi-arrow-left text-xs"></i><span><?= esc(lang('App.action.back')) ?></span></a>
   </div>
  </div>

  <!-- User Profile Header Card -->
  <div class="card card-body flex flex-col md:flex-row items-center gap-6">
   <div class="relative w-24 h-24 rounded-full overflow-hidden border-4 border-ld bg-lightprimary flex items-center justify-center text-primary font-bold text-3xl shrink-0">
    <?php if ($pImg): ?>
     <img :src="avatarPreviewUrl || '<?= esc($pImg, 'js') ?>'" alt="Avatar" class="w-full h-full object-cover" />
    <?php else: ?>
     <template x-if="avatarPreviewUrl">
      <img :src="avatarPreviewUrl" alt="Avatar" class="w-full h-full object-cover" />
     </template>
     <span x-show="!avatarPreviewUrl"><?= esc($userInitials) ?></span>
    <?php endif; ?>
   </div>
   <div class="space-y-1 text-center md:text-left grow">
    <h3 class="text-xl font-bold text-ld"><?= esc($fullName) ?></h3>
    <p class="text-xs text-muted font-mono">@<?= esc($uName) ?> &bull; <?= esc($uEmail ?: lang('UserMng.email_not_specified')) ?></p>
    <div class="flex flex-wrap items-center justify-center md:justify-start gap-2 pt-2">
     <span :class="isActive ? 'badge-success' : 'badge-error'" x-text="isActive ? '<?= esc(lang('UserMng.active'), 'js') ?>' : '<?= esc(lang('UserMng.inactive'), 'js') ?>'"><?= esc($uActive ? lang('UserMng.active') : lang('UserMng.inactive')) ?></span>
     <span class="badge-primary"><?= esc(lang('UserMng.id')) ?>: #<?= (int) $uId ?></span>
     <?php if ($isReadOnly): ?>
      <span class="badge-warning"><i class="pi pi-eye text-xs"></i><span><?= esc(lang('UserMng.readonly_badge')) ?></span></span>
     <?php endif; ?>
     <template x-for="gKey in userGroups" :key="'hdr-grp-' + gKey">
      <span :class="getGroupBadgeClass(gKey)">
       <i x-show="String(gKey).toLowerCase() === 'superadmin'" class="pi pi-shield text-xs"></i>
       <span x-text="getGroupTitle(gKey)"></span>
      </span>
     </template>
     <?php if ($canManagePerms): ?>
      <button type="button" x-show="userPermissions.length > 0" x-cloak @click="switchTab('permissions'); activeCategory = '__direct__'" class="badge-warning cursor-pointer hover:opacity-85 transition-opacity">
       <i class="pi pi-key text-xs"></i>
       <span x-text="`+${userPermissions.length} <?= esc(lang('UserMng.direct_perms_sfx'), 'js') ?>`"></span>
      </button>
     <?php else: ?>
      <span x-show="userPermissions.length > 0" x-cloak class="badge-warning">
       <i class="pi pi-key text-xs"></i>
       <span x-text="`+${userPermissions.length} <?= esc(lang('UserMng.direct_perms_sfx'), 'js') ?>`"></span>
      </span>
     <?php endif; ?>
     <?php foreach (($moduleProfileTabs ?? []) as $mTab):
         if (! empty($mTab['headerBadge'])): ?>
      <span class="badge-secondary"><i class="<?= esc($mTab['icon'] ?? 'pi pi-box', 'attr') ?> me-1 text-xs"></i><?= esc($mTab['headerBadge']) ?></span>
     <?php endif;
     endforeach; ?>
    </div>
   </div>
  </div>

  <!-- Main Navigation Tabs -->
  <nav class="tab-bar">
   <?php foreach ($navTabs as $nTab): ?>
    <button type="button" @click="switchTab('<?= esc($nTab['key'], 'js') ?>')" :class="activeTab === '<?= esc($nTab['key'], 'js') ?>' ? 'tab-item-active' : ''" class="tab-item whitespace-nowrap">
     <i class="<?= esc($nTab['icon'], 'attr') ?> text-sm"></i>
     <span><?= esc($nTab['label']) ?></span>
     <?php if ($nTab['key'] === 'permissions'): ?>
      <span x-show="userPermissions.length > 0" x-cloak class="badge-warning font-mono ms-1" x-text="`+${userPermissions.length}`"></span>
      <span x-show="isPermissionsDirty" x-cloak class="w-2 h-2 rounded-full bg-warning inline-block shrink-0" title="<?= esc(lang('UserMng.unsaved_perms_warning'), 'attr') ?>"></span>
     <?php endif; ?>
    </button>
   <?php endforeach; ?>
  </nav>

  <!-- Tab Contents Card Container -->
  <div class="card card-body">
   <!-- 1. TAB: PROFILE INFORMATION -->
   <div x-show="activeTab === 'profile'">
    <form action="<?= esc(site_url("usermng/updateprofile/{$uId}"), 'attr') ?>" method="post" enctype="multipart/form-data" @submit="handleFormSubmit('profileSubmitting', $event)" class="space-y-6">
     <?= csrf_field() ?>
     <input type="hidden" name="id" value="<?= (int) ($profile->id ?? 0) ?>">
     <input type="hidden" name="user_id" value="<?= (int) $uId ?>">
     <input type="hidden" name="expectedUpdatedAt" value="<?= esc($pUpdatedAt, 'attr') ?>">
     <input type="hidden" name="active" :value="isActive ? 1 : 0">
     <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="surface-box space-y-4 text-center">
       <h4 class="text-xs font-bold text-ld uppercase tracking-wider"><?= esc(lang('UserMng.profile_image.title')) ?></h4>
       <div class="relative w-32 h-32 mx-auto rounded-md overflow-hidden border-2 border-ld bg-white dark:bg-dark flex items-center justify-center">
        <template x-if="avatarPreviewUrl">
         <img :src="avatarPreviewUrl" alt="Avatar" class="w-full h-full object-cover" />
        </template>
        <?php if ($pImg): ?>
         <img x-show="!avatarPreviewUrl" src="<?= esc($pImg, 'attr') ?>" alt="Avatar" class="w-full h-full object-cover" />
        <?php else: ?>
         <div x-show="!avatarPreviewUrl" class="w-full h-full flex items-center justify-center text-muted font-bold text-4xl"><?= esc($userInitials) ?></div>
        <?php endif; ?>
       </div>
       <?php if (! $isReadOnly): ?>
        <div class="space-y-2">
         <label class="btn w-full justify-center text-xs font-semibold cursor-pointer">
          <i :class="imageUploading ? 'pi pi-spin pi-spinner' : 'pi pi-upload'" class="text-xs me-1"></i>
          <span><?= esc(lang('UserMng.upload_image')) ?></span>
          <input type="file" name="image" class="hidden" accept="image/jpeg,image/png,image/webp" :disabled="imageUploading" @change="handleAvatarPreview($event, '<?= esc(site_url("usermng/updateProfileImage/{$uId}"), 'js') ?>')" />
         </label>
         <p x-show="avatarFileName" x-cloak class="text-xs font-semibold text-primary truncate" x-text="'<?= esc(lang('UserMng.selected_file_prefix'), 'js') ?> ' + avatarFileName"></p>
         <p class="text-xs text-muted"><?= esc(lang('UserMng.image_format_hint')) ?></p>
        </div>
       <?php endif; ?>
      </div>

      <div class="lg:col-span-2 space-y-4">
       <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <?php foreach ([['first_name', lang('UserMng.name'), $fName], ['last_name', lang('UserMng.lastName'), $lName]] as [$fKey, $fLbl, $fVal]): ?>
         <div class="space-y-1">
          <label class="form-label text-xs"><?= esc($fLbl) ?> <span class="text-error">*</span></label>
          <input type="text" name="<?= esc($fKey, 'attr') ?>" value="<?= esc($fVal, 'attr') ?>" minlength="2" maxlength="50" class="form-control text-xs" required <?= $isReadOnly ? 'disabled' : '' ?> />
         </div>
        <?php endforeach; ?>
        <div class="space-y-1">
         <label class="form-label text-xs"><?= esc(lang('UserMng.gender')) ?></label>
         <?php
         $curGenderLoc = strtolower((string) ($activeLang ?? ''));
         if ($curGenderLoc === '') {
             $curGenderLoc = lang('UserMng.gender_male') === 'Male'
                 ? 'en'
                 : (lang('UserMng.gender_male') === lang('UserMng.gender_male', [], 'de') ? 'de' : 'tr');
         }
         $genderOpts   = is_array($yxlOptions['gender'] ?? null) ? $yxlOptions['gender'] : [];
         ?>
         <select name="gender" class="form-select text-xs" <?= $isReadOnly ? 'disabled' : '' ?>>
          <option value=""><?= esc(lang('UserMng.select')) ?></option>
          <?php if ($genderOpts !== []): ?>
           <?php foreach ($genderOpts as $gOpt):
               $gCode = (string) ($gOpt['code'] ?? '');
               $gName = is_array($gOpt['name'] ?? null)
                   ? (string) ($gOpt['name'][$curGenderLoc] ?? $gOpt['name']['tr'] ?? $gOpt['name']['en'] ?? $gCode)
                   : (string) ($gOpt['name'] ?? $gCode);
               ?>
            <option value="<?= esc($gCode, 'attr') ?>" <?= strtolower($pGender) === strtolower($gCode) ? 'selected' : '' ?>><?= esc($gName) ?></option>
           <?php endforeach; ?>
          <?php else: ?>
           <option value="male" <?= strtolower($pGender) === 'male' ? 'selected' : '' ?>><?= esc(lang('UserMng.gender_male')) ?></option>
           <option value="female" <?= strtolower($pGender) === 'female' ? 'selected' : '' ?>><?= esc(lang('UserMng.gender_female')) ?></option>
          <?php endif; ?>
         </select>
        </div>
        <div class="space-y-1">
         <label class="form-label text-xs"><?= esc(lang('UserMng.age')) ?></label>
         <input type="number" name="age" value="<?= esc($pAge, 'attr') ?>" min="1" max="149" class="form-control text-xs" <?= $isReadOnly ? 'disabled' : '' ?> />
        </div>
        <div class="space-y-1 sm:col-span-2">
         <label class="form-label text-xs"><?= esc(lang('UserMng.phone_number')) ?></label>
         <div class="flex gap-2">
          <select name="phone_country_code" class="form-select w-36 shrink-0 text-xs" <?= $isReadOnly ? 'disabled' : '' ?>>
           <option value=""><?= esc(lang('UserMng.code_short')) ?></option>
           <?php foreach (($phoneCodes ?? []) as $pc):
               $pcCode = (string) ($pc['phonecode'] ?? ltrim((string) ($pc['phone_code'] ?? ''), '+')); ?>
            <option value="<?= esc($pcCode, 'attr') ?>" <?= $pcCode !== '' && ltrim($pPhoneCode, '+') === $pcCode ? 'selected' : '' ?>>+<?= esc($pcCode) ?> <?= esc((string) ($pc['name'] ?? '')) ?></option>
           <?php endforeach; ?>
          </select>
          <input type="text" name="phone" value="<?= esc($pPhone, 'attr') ?>" minlength="7" maxlength="20" placeholder="5XX XXX XX XX" class="form-control grow text-xs" <?= $isReadOnly ? 'disabled' : '' ?> />
         </div>
        </div>
        <?php foreach ([['nationality', lang('UserMng.nationality'), $pNationality], ['country', lang('UserMng.country'), $pCountry]] as [$cKey, $cLbl, $cVal]): ?>
         <div class="space-y-1">
          <label class="form-label text-xs"><?= esc($cLbl) ?></label>
          <select name="<?= esc($cKey, 'attr') ?>" <?= $cKey === 'country' ? '@change="loadCitiesForCountry($event.target.value)"' : '' ?> class="form-select text-xs" <?= $isReadOnly ? 'disabled' : '' ?>>
           <option value=""><?= esc(lang('UserMng.select')) ?></option>
           <?php foreach (($allCountries ?? []) as $c): ?>
            <option value="<?= esc($c['id'], 'attr') ?>" <?= $cVal == $c['id'] ? 'selected' : '' ?>><?= esc($c['text']) ?></option>
           <?php endforeach; ?>
          </select>
         </div>
        <?php endforeach; ?>
        <div class="space-y-1 sm:col-span-2">
         <label class="form-label text-xs"><?= esc(lang('UserMng.city')) ?></label>
         <select name="city" x-ref="profileCitySelect" :disabled="<?= $isReadOnly ? 'true' : 'citiesLoading' ?>" class="form-select text-xs" <?= $isReadOnly ? 'disabled' : '' ?>>
          <option value=""><?= esc(lang('UserMng.select')) ?></option>
          <?php foreach (($cities ?? []) as $ct): ?>
           <option value="<?= esc($ct['id'], 'attr') ?>" <?= $pCity == $ct['id'] ? 'selected' : '' ?>><?= esc($ct['name'] ?? $ct['text'] ?? '') ?></option>
          <?php endforeach; ?>
         </select>
        </div>
        <div class="sm:col-span-2 pt-2">
         <?php if ($uIsSelf || $isReadOnly): ?>
          <div class="flex items-center justify-between surface-box opacity-70 cursor-not-allowed">
           <div>
            <span class="text-xs font-bold text-ld block"><?= esc($uActive ? lang('UserMng.user_account_active') : lang('UserMng.user_account_passive_label')) ?></span>
            <span class="text-xs text-muted"><?= esc($uIsSelf ? lang('UserMng.self_status_locked_hint') : lang('UserMng.readonly_badge')) ?></span>
           </div>
           <button type="button" disabled class="toggle-track <?= $uActive ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray' ?> cursor-not-allowed"><span class="toggle-thumb <?= $uActive ? 'ml-5' : 'ml-0' ?>"></span></button>
          </div>
         <?php else: ?>
          <div @click="isActive = !isActive" class="flex items-center justify-between surface-box cursor-pointer hover:border-primary/40 transition">
           <div>
            <span class="text-xs font-bold text-ld block"><?= esc(lang('UserMng.user_account_active')) ?></span>
            <span class="text-xs text-muted" x-text="isActive ? '<?= esc(lang('UserMng.user_can_login'), 'js') ?>' : '<?= esc(lang('UserMng.user_account_passive'), 'js') ?>'"></span>
           </div>
           <button type="button" role="switch" :aria-checked="isActive ? 'true' : 'false'" aria-label="<?= esc(lang('UserMng.user_account_active'), 'attr') ?>" :class="isActive ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray'" class="toggle-track"><span :class="isActive ? 'ml-5' : 'ml-0'" class="toggle-thumb"></span></button>
          </div>
         <?php endif; ?>
        </div>
       </div>
      </div>
     </div>
     <?php if (! $isReadOnly): ?>
      <div class="form-actions">
       <button type="submit" :disabled="profileSubmitting" class="btn text-xs font-bold"><i :class="profileSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('UserMng.update_profile_btn')) ?></span></button>
      </div>
     <?php endif; ?>
    </form>
   </div>

   <!-- 2. DYNAMIC MODULE PROFILE TABS -->
   <?php foreach (($moduleProfileTabs ?? []) as $mTab): ?>
    <?php if (! empty($mTab['view'])): ?>
     <div x-show="activeTab === '<?= esc($mTab['key'], 'js') ?>'" x-cloak>
      <fieldset <?= $isReadOnly ? 'disabled' : '' ?> class="border-0 p-0 m-0 min-w-0">
       <?= $this->setData(['mTab' => $mTab, 'tabData' => $mTab['data'] ?? [], 'user' => $user ?? null, 'profile' => $profile ?? null, 'targetUserId' => (int) $uId, 'scope' => 'usermng', 'isReadOnly' => $isReadOnly])->include((string) $mTab['view']) ?>
      </fieldset>
     </div>
    <?php elseif (! empty($mTab['fields']) && is_array($mTab['fields'])):
        $mTabKey    = (string) ($mTab['key'] ?? '');
        $mTabValues = is_array($mTab['values'] ?? null) ? $mTab['values'] : [];
    ?>
     <div x-show="activeTab === '<?= esc($mTabKey, 'js') ?>'" x-cloak>
      <form action="<?= esc(site_url("usermng/module-tab/{$uId}/{$mTabKey}"), 'attr') ?>" method="post" @submit="handleFormSubmit('moduleTabSubmitting', $event)" class="space-y-6">
       <?= csrf_field() ?>
       <div class="surface-box page-header">
        <div class="flex items-center gap-3.5">
         <div class="section-icon-box"><i class="<?= esc((string) ($mTab['icon'] ?? 'pi pi-box'), 'attr') ?> text-lg"></i></div>
         <div>
          <div class="flex items-center gap-2">
           <h4 class="text-sm font-bold text-ld"><?= esc((string) ($mTab['title'] ?? '')) ?></h4>
           <?php if (! empty($mTab['badge'])): ?><span class="badge-md text-xs"><?= esc((string) $mTab['badge']) ?></span><?php endif; ?>
          </div>
          <?php if (! empty($mTab['subtitle'])): ?><p class="text-xs text-muted mt-0.5"><?= esc((string) $mTab['subtitle']) ?></p><?php endif; ?>
         </div>
        </div>
        <span class="text-xs font-mono text-muted shrink-0"><?= esc((string) ($mTab['moduleTitle'] ?? '')) ?></span>
       </div>
       <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <?php foreach ($mTab['fields'] as $mField):
            $fNameKey = (string) ($mField['name'] ?? '');
            $fVal     = (string) ($mTabValues[$fNameKey] ?? '');
            $fType    = (string) ($mField['type'] ?? 'text');
            $fColSpan = ((int) ($mField['colSpan'] ?? 1)) === 2 ? 'md:col-span-2' : '';
        ?>
         <div class="space-y-1 <?= esc($fColSpan, 'attr') ?>">
          <label class="form-label text-xs"><?= esc((string) ($mField['label'] ?? $fNameKey)) ?></label>
          <?php if ($fType === 'select'): ?>
           <select name="<?= esc($fNameKey, 'attr') ?>" class="form-select text-xs" <?= $isReadOnly ? 'disabled' : '' ?>>
            <?php foreach ((array) ($mField['options'] ?? []) as $opt): ?>
             <option value="<?= esc((string) ($opt['value'] ?? ''), 'attr') ?>" <?= $fVal === (string) ($opt['value'] ?? '') ? 'selected' : '' ?>><?= esc((string) ($opt['label'] ?? '')) ?></option>
            <?php endforeach; ?>
           </select>
          <?php elseif ($fType === 'textarea'): ?>
           <textarea name="<?= esc($fNameKey, 'attr') ?>" rows="3" placeholder="<?= esc((string) ($mField['placeholder'] ?? ''), 'attr') ?>" class="form-control text-xs" <?= $isReadOnly ? 'disabled' : '' ?>><?= esc($fVal) ?></textarea>
          <?php else: ?>
           <input type="text" name="<?= esc($fNameKey, 'attr') ?>" value="<?= esc($fVal, 'attr') ?>" placeholder="<?= esc((string) ($mField['placeholder'] ?? ''), 'attr') ?>" class="form-control text-xs" <?= $isReadOnly ? 'disabled' : '' ?> />
          <?php endif; ?>
         </div>
        <?php endforeach; ?>
       </div>
       <?php if (! $isReadOnly): ?>
        <div class="form-actions">
         <button type="submit" :disabled="moduleTabSubmitting" class="btn text-xs font-bold"><i :class="moduleTabSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc((string) ($mTab['title'] ?? '')) ?> <?= esc(lang('UserMng.save_tab_info_sfx')) ?></span></button>
        </div>
       <?php endif; ?>
      </form>
     </div>
    <?php endif; ?>
   <?php endforeach; ?>

   <!-- 3. TAB: NOTES -->
   <div x-show="activeTab === 'notes'" x-cloak>
    <form action="<?= esc(site_url("usermng/updatenotes/{$uId}"), 'attr') ?>" method="post" @submit="handleFormSubmit('notesSubmitting', $event)" class="space-y-6">
     <?= csrf_field() ?>
     <input type="hidden" name="expectedUpdatedAt" value="<?= esc($pUpdatedAt, 'attr') ?>">
     <div class="alert-info text-xs"><i class="pi pi-info-circle text-base"></i><span><?= esc(lang('UserMng.admin_notes_hint')) ?></span></div>
     <div class="space-y-1">
      <label class="form-label text-xs"><?= esc(lang('UserMng.admin_notes_label')) ?></label>
      <textarea name="notes" rows="6" maxlength="5000" placeholder="<?= esc(lang('UserMng.admin_notes_placeholder'), 'attr') ?>" class="form-control p-4 text-xs" <?= $isReadOnly ? 'readonly disabled' : '' ?>><?= esc($pNotes) ?></textarea>
     </div>
     <?php if (! $isReadOnly): ?>
      <div class="form-actions">
       <button type="submit" :disabled="notesSubmitting" class="btn text-xs font-bold"><i :class="notesSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('UserMng.save_notes_btn')) ?></span></button>
      </div>
     <?php endif; ?>
    </form>
   </div>

   <!-- 4. TAB: SECURITY & PASSWORD + AUDIT TRAIL -->
   <?= $this->setData(['uId' => $uId, 'uName' => $uName, 'uEmail' => $uEmail, 'uIsSelf' => $uIsSelf, 'isReadOnly' => $isReadOnly, 'auditHistory' => $auditHistory ?? []])->include('Modules\UserMng\Views\usermng\edit\security_panel') ?>

   <?php if ($canManagePerms): ?>
    <?= $this->setData(['uId' => $uId, 'uName' => $uName])->include('Modules\UserMng\Views\usermng\edit\permissions_panel') ?>
   <?php endif; ?>
  </div>

  <?= $this->include('Modules\UserMng\Views\usermng\edit\helpers_script') ?>
  <?= $this->include('Modules\UserMng\Views\usermng\edit\script') ?>

  <!-- Sudo Mode Confirmation Modal (`428 SUDO_REQUIRED`) -->
  <template x-teleport="body">
   <div x-show="sudoModal.open" x-cloak role="dialog" aria-modal="true" @keydown.escape.window="sudoModal.open && !securitySubmitting && !permissionsSubmitting && (sudoModal.open = false)" @click.self="!securitySubmitting && !permissionsSubmitting && (sudoModal.open = false)" class="modal-backdrop">
    <div class="modal-card max-w-md p-6 space-y-4">
     <div class="flex items-start justify-between gap-3">
      <div class="flex items-center gap-3">
       <div class="section-icon-box-warning"><i class="pi pi-lock text-base"></i></div>
       <div>
        <h3 class="text-base font-bold text-ld"><?= esc(lang('App.sudo.title')) ?></h3>
        <p class="text-xs text-muted mt-0.5"><?= esc(lang('App.sudo.desc')) ?></p>
       </div>
      </div>
      <button type="button" @click="sudoModal.open = false" aria-label="<?= esc(lang('App.action.cancel'), 'attr') ?>" class="text-muted hover:text-ld cursor-pointer">
       <i class="pi pi-times text-base"></i>
      </button>
     </div>
     <div @keydown.enter.prevent="sudoModal.password.trim() ? submitSudoProtectedForm(sudoModal.targetRef, sudoModal.flagName, sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" class="space-y-4">
      <div>
       <label for="usermng-edit-sudo-pwd" class="form-label"><?= esc(lang('Settings.sec_policy.sudo_password_label')) ?></label>
       <input id="usermng-edit-sudo-pwd" type="password" maxlength="72" x-model="sudoModal.password" autocomplete="current-password" class="form-control text-sm">
       <p x-show="sudoModal.error !== ''" x-cloak class="form-error mt-1" x-text="sudoModal.error"></p>
      </div>
      <div class="form-actions">
       <button type="button" @click="sudoModal.open = false" :disabled="securitySubmitting || permissionsSubmitting" class="btn-outline">
        <span><?= esc(lang('App.action.cancel')) ?></span>
       </button>
       <button type="button" @click="sudoModal.password.trim() ? submitSudoProtectedForm(sudoModal.targetRef, sudoModal.flagName, sudoModal.password) : (sudoModal.error = '<?= esc(lang('App.sudo.required'), 'js') ?>')" :disabled="securitySubmitting || permissionsSubmitting" class="btn">
        <i :class="(securitySubmitting || permissionsSubmitting) ? 'pi pi-spin pi-spinner text-xs' : 'pi pi-check text-xs'"></i>
        <span><?= esc(lang('App.sudo.confirm_btn')) ?></span>
       </button>
      </div>
     </div>
    </div>
   </div>
  </template>
 </div>
<?php endif; ?>

<?= $this->endSection() ?>
