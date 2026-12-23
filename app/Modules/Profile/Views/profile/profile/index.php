<?= $this->extend('Modules\ThemeMng\Views\layout\tailwind') ?>
<?= $this->section('title') ?><?= esc(lang('Profile.profile_page.title')) ?> - <?= esc($siteTitle ?? lang('App.fallback_brand.title')) ?><?= $this->endSection() ?>
<?= $this->section('content') ?>
<?php
/**
 * ============================================================================
 * Profile — Dual-Engine View Template (`profile/profile/index.php`)
 * ============================================================================
 * - Called By : `Modules\Profile\Controllers\ProfileController::profile()`
 * - Vue Mode  : Includes `Modules\Profile\Views\profile\profile\content` (`UserProfile.vue`)
 * - HTML Mode : Renders the Profile & dynamic tabs and delegates Security/Modals/Script siblings.
 *
 * @var \CodeIgniter\View\View           $this
 * @var string|null                      $frontendEngine
 * @var string                           $viewFolder
 * @var string                           $subViewFolder
 * @var object|array<string, mixed>      $profile
 * @var object|array<string, mixed>      $user
 * @var string|null                      $userEmail
 * @var string|null                      $profileThumbUrl
 * @var list<array<string, mixed>>       $moduleProfileTabs
 * @var array<string, mixed>             $yxlOptions
 * @var list<array<string, mixed>>       $allCountries
 * @var list<object|array<string,mixed>> $cities
 * @var list<array<string, mixed>>       $phoneCodes
 * @var array<string, mixed>             $googleData
 * @var bool|null                        $canAction
 * @var bool|null                        $canViewDetails
 * @var bool|null                        $isSuperAdmin
 * @var list<array<string, mixed>>       $loginHistory
 * @var list<array<string, mixed>>       $auditHistory
 * @var bool|null                        $isMagicLogin
 * @var bool|null                        $hasLocalPassword
 * @var bool|null                        $googleOAuthConfigured
 * @var string|null                      $activeLocale
 * @var string|null                      $pendingVerifyToken
 * @var string|null                      $siteTitle
 */
$currentEngine = session()->get('frontend_engine') ?? ($frontendEngine ?? 'html');
?>
<?php if ($currentEngine === 'vue'): ?>
<?= $this->include("Modules\\Profile\\Views\\{$viewFolder}\\{$subViewFolder}\\content"); ?>
<?php else: ?>
<?php
$pVal           = static fn (string $k, string $d = ''): string => (string) (is_object($profile) ? ($profile->{$k} ?? $d) : ($profile[$k] ?? $d));
$pFirstName     = $pVal('first_name');
$pLastName      = $pVal('last_name');
$pPhone         = $pVal('phone');
$pAge           = $pVal('age');
$pGender        = $pVal('gender');
$pCountry       = $pVal('country', 'TR');
$pCity          = $pVal('city');
$pNationality   = $pVal('nationality');
$pPhoneCode     = $pVal('phone_country_code');
$pUpdatedAt     = $pVal('updated_at');
$pThumbUrl      = (string) ($profileThumbUrl ?? '');
$pFullName      = trim("{$pFirstName} {$pLastName}") ?: lang('Profile.user_fallback');
$uEmail         = (string) ($userEmail ?? '');
if ($uEmail === '' && is_object($user ?? null)) {
    $uEmail = (string) ($user->getEmail() ?? ($user->email ?? ''));
} elseif ($uEmail === '' && is_array($user ?? null)) {
    $uEmail = (string) ($user['email'] ?? '');
}
$pFirstCharBase = $pFirstName ?: ($uEmail ?: 'P');
$pInitials      = mb_strtoupper(mb_substr($pFirstCharBase, 0, 1, 'UTF-8'), 'UTF-8');
$canAct         = ! empty($canAction);
$successMsg     = session()->getFlashdata('status') ?? session()->getFlashdata('success') ?? session()->getFlashdata('message');
$errorMsg       = session()->getFlashdata('error') ?? (session()->getFlashdata('errors') ? implode(' ', (array) session()->getFlashdata('errors')) : null);

$navTabs = [['key' => 'profile', 'icon' => 'pi pi-user', 'title' => lang('Profile.profile_page.tab_profile')]];
foreach (($moduleProfileTabs ?? []) as $mTab) {
    $navTabs[] = ['key' => (string) $mTab['key'], 'icon' => (string) ($mTab['icon'] ?? 'pi pi-box'), 'title' => (string) $mTab['title']];
}
$navTabs[] = ['key' => 'security', 'icon' => 'pi pi-lock', 'title' => lang('Profile.profile_page.tab_security')];
?>
<div class="py-4 space-y-6 text-ld select-text" x-data="userProfilePageState">
<?php
$flashMessages = [
    ['msg' => $successMsg, 'cls' => 'alert-success', 'icon' => 'pi pi-check-circle'],
    ['msg' => $errorMsg,   'cls' => 'alert-error',   'icon' => 'pi pi-exclamation-triangle'],
];
foreach ($flashMessages as $fm): if ($fm['msg']): ?>
<div class="<?= esc($fm['cls'], 'attr') ?> items-center text-xs font-bold"><i class="<?= esc($fm['icon'], 'attr') ?> text-lg shrink-0"></i><span><?= esc((string) $fm['msg']) ?></span></div>
<?php endif; endforeach; ?>

<?php if (! empty($pendingVerifyToken)): ?>
<div class="alert-info flex flex-wrap items-center justify-between gap-3">
 <div class="flex items-center gap-2.5 text-xs font-semibold">
  <i class="pi pi-envelope text-base shrink-0"></i>
  <span><?= esc(lang('Profile.profile_page.confirm_email_link_prompt')) ?></span>
 </div>
 <?php if ($canAct): ?>
 <form action="<?= esc(site_url('/profile/verify-email/' . rawurlencode((string) $pendingVerifyToken)), 'attr') ?>" method="post" class="shrink-0">
  <?= csrf_field() ?>
  <button type="submit" class="btn-sm"><i class="pi pi-check text-xs"></i><span><?= esc(lang('Profile.profile_page.confirm_email_link_btn')) ?></span></button>
 </form>
 <?php endif; ?>
</div>
<?php endif; ?>

<div class="page-header">
 <div>
  <h1 class="page-title">
   <div class="section-icon-box"><i class="pi pi-user text-base"></i></div>
   <span><?= esc(lang('Profile.profile_page.title')) ?></span>
  </h1>
  <nav class="mt-1"><ol class="breadcrumb"><li><a href="<?= esc(site_url('/dashboard'), 'attr') ?>" class="breadcrumb-link"><?= esc(lang('App.home')) ?></a></li><li class="text-muted">/</li><li class="text-ld font-medium"><?= esc(lang('Profile.profile_page.breadcrumb')) ?></li></ol></nav>
 </div>
 <?php if (! $canAct): ?>
 <span class="badge-warning"><i class="pi pi-eye text-xs"></i> <?= esc(lang('Profile.readonly_badge')) ?></span>
 <?php endif; ?>
</div>

<!-- Header Avatar Card -->
<div class="card card-body flex flex-col sm:flex-row items-center gap-6">
 <div <?= $canAct ? '@click="openCameraModal()"' : '' ?> class="relative w-24 h-24 rounded-full overflow-hidden border-4 border-ld bg-lightprimary flex items-center justify-center text-primary font-bold text-3xl shrink-0 <?= $canAct ? 'cursor-pointer group' : '' ?> shadow-xs" title="<?= $canAct ? esc(lang('Profile.profile_page.change_photo'), 'attr') : '' ?>">
  <?php if (! empty($pThumbUrl)): ?><img src="<?= esc($pThumbUrl, 'attr') ?>" alt="Avatar" class="w-full h-full object-cover" /><?php else: ?><span><?= esc($pInitials) ?></span><?php endif; ?>
  <?php if ($canAct): ?><div class="absolute inset-0 bg-dark/50 backdrop-blur-xs flex flex-col items-center justify-center text-white opacity-0 group-hover:opacity-100 transition-opacity"><i class="pi pi-camera text-xl mb-0.5"></i><span class="text-xs font-semibold"><?= esc(lang('Profile.profile_page.change')) ?></span></div><?php endif; ?>
 </div>
 <div class="space-y-1 text-center sm:text-left grow">
  <div class="flex items-center gap-2.5 flex-wrap justify-center sm:justify-start">
   <h3 class="text-xl font-bold text-ld"><?= esc($pFullName) ?></h3>
   <?php foreach (($moduleProfileTabs ?? []) as $mTab): if (! empty($mTab['headerBadge'])): ?>
   <span class="badge-primary"><i class="<?= esc($mTab['icon'] ?? 'pi pi-tag', 'attr') ?> text-xs"></i><span><?= esc((string) $mTab['headerBadge']) ?></span></span>
   <?php endif; endforeach; ?>
  </div>
  <?php if (! empty($uEmail)): ?><p class="text-xs text-muted font-mono" x-text="currentEmail"><?= esc((string) $uEmail) ?></p><?php endif; ?>
  <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2.5 pt-2">
   <span class="badge-success"><?= esc(lang('Profile.profile_page.logged_in')) ?></span>
   <?php if ($canAct): ?>
   <button type="button" @click="openCameraModal()" class="btn-light-primary"><i class="pi pi-camera text-xs"></i><span><?= esc(lang('Profile.profile_page.change_photo_cam')) ?></span></button>
   <?php endif; ?>
  </div>
 </div>
</div>

<!-- Tabs Navigation -->
<nav class="tab-bar">
 <?php foreach ($navTabs as $nTab): ?>
  <button type="button" @click="setActiveTab('<?= esc($nTab['key'], 'js') ?>')" :class="activeTab === '<?= esc($nTab['key'], 'js') ?>' ? 'tab-item-active' : ''" class="tab-item whitespace-nowrap"><i class="<?= esc($nTab['icon'], 'attr') ?> text-xs"></i><span><?= esc($nTab['title']) ?></span></button>
 <?php endforeach; ?>
</nav>

<?php if (! $canAct): ?>
<div class="alert-info items-center text-xs font-semibold">
 <i class="pi pi-info-circle text-base shrink-0"></i>
 <span><?= esc(lang('Profile.readonly_notice')) ?></span>
</div>
<?php endif; ?>

<div x-show="liveToastMsg !== ''" x-cloak x-transition class="alert-success items-center p-2.5 text-xs font-semibold"><i class="pi pi-check-circle text-xs shrink-0"></i><span x-text="liveToastMsg"></span></div>
<div x-show="liveErrorMsg !== ''" x-cloak x-transition class="alert-error items-center p-2.5 text-xs font-semibold"><i class="pi pi-exclamation-triangle text-xs shrink-0"></i><span x-text="liveErrorMsg"></span></div>

<!-- Form Cards -->
<div class="card card-body">
 <!-- Tab 1: Profile Info -->
 <div x-show="activeTab === 'profile'">
  <form action="<?= esc(site_url('/profile/update'), 'attr') ?>" method="post" enctype="multipart/form-data" @input="markDirty()" @submit="if (profileSubmitting) { $event.preventDefault(); return; } clearDirty(); profileSubmitting = true" class="space-y-6">
   <?= csrf_field(); ?>
   <input type="hidden" name="expectedUpdatedAt" value="<?= esc((string) $pUpdatedAt, 'attr') ?>" />
   <div class="surface-box flex items-center justify-between gap-3 flex-wrap p-4 rounded-md border border-ld">
    <div class="flex items-center gap-3.5">
     <div class="section-icon-box"><i class="pi pi-envelope text-lg"></i></div>
     <div>
      <label class="block text-xs font-semibold text-muted"><?= esc(lang('Profile.profile_page.email_label')) ?></label>
      <span class="text-sm font-bold text-ld font-mono" x-text="currentEmail"><?= esc((string) $uEmail) ?></span>
     </div>
    </div>
    <?php if ($canAct): ?>
    <button type="button" @click="openEmailModal()" class="btn-outline text-xs font-bold shrink-0"><i class="pi pi-pencil text-xs text-primary"></i><span><?= esc(lang('Profile.profile_page.change_email')) ?></span></button>
    <?php endif; ?>
   </div>
   <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
    <?php foreach ([['first_name', lang('Profile.profile_page.first_name'), $pFirstName], ['last_name', lang('Profile.profile_page.last_name'), $pLastName]] as [$fKey, $fLabel, $fDef]): ?>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc($fLabel) ?> <span class="text-error">*</span></label>
     <input type="text" name="<?= esc($fKey, 'attr') ?>" value="<?= esc((string) old($fKey, $fDef), 'attr') ?>" minlength="2" maxlength="50" <?= $canAct ? '' : 'disabled' ?> class="form-control disabled:opacity-60" required />
    </div>
    <?php endforeach; ?>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.gender')) ?></label>
     <select name="gender" <?= $canAct ? '' : 'disabled' ?> class="form-select disabled:opacity-60">
      <option value=""><?= esc(lang('Profile.profile_page.select_gender')) ?></option>
      <?php
      $curLang = (string) ($activeLocale ?? 'tr');
      foreach (($yxlOptions['gender'] ?? []) as $opt):
          $code     = (string) ($opt['code'] ?? '');
          $optNames = $opt['name'] ?? null;
          if (is_array($optNames)) {
              $label = (string) ($optNames[$curLang] ?? $optNames['tr'] ?? $code);
          } else {
              $label = (string) ($optNames ?? $code);
          }
      ?>
      <option value="<?= esc($code, 'attr') ?>" <?= (old('gender', $pGender) === $code) ? 'selected' : '' ?>><?= esc((string) $label) ?></option>
      <?php endforeach; ?>
     </select>
    </div>
    <?php foreach ([['nationality', lang('Profile.nationality'), (string) old('nationality', $pNationality)], ['country', lang('Profile.profile_page.country'), (string) old('country', $pCountry ?: 'TR')]] as [$cField, $cLabel, $cVal]): ?>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc($cLabel) ?></label>
     <select name="<?= esc($cField, 'attr') ?>" <?= $cField === 'country' ? '@change="loadCitiesForCountry($event.target.value)"' : '' ?> <?= $canAct ? '' : 'disabled' ?> class="form-select disabled:opacity-60">
      <option value=""><?= esc(lang('Profile.profile_page.select_country')) ?></option>
      <?php foreach (($allCountries ?? []) as $country): $cId = (string) ($country['id'] ?? ''); ?>
      <option value="<?= esc($cId, 'attr') ?>" <?= ($cVal === $cId) ? 'selected' : '' ?>><?= esc((string) ($country['text'] ?? $cId)) ?></option>
      <?php endforeach; ?>
     </select>
    </div>
    <?php endforeach; ?>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.city')) ?></label>
     <select name="city" x-ref="profileCitySelect" :disabled="<?= $canAct ? 'citiesLoading' : 'true' ?>" class="form-select disabled:opacity-60">
      <option value=""><?= esc(lang('Profile.profile_page.select_city')) ?></option>
      <?php foreach (($cities ?? []) as $city):
          $cityName = is_object($city) ? ($city->name ?? '') : ($city['name'] ?? '');
          $cityId   = is_object($city) ? ($city->id ?? '') : ($city['id'] ?? '');
      ?>
      <option value="<?= esc((string) $cityId, 'attr') ?>" <?= (old('city', $pCity) == $cityId || old('city', $pCity) == $cityName) ? 'selected' : '' ?>><?= esc((string) $cityName) ?></option>
      <?php endforeach; ?>
     </select>
    </div>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.phone')) ?></label>
     <div class="flex gap-2">
      <select name="phone_country_code" <?= $canAct ? '' : 'disabled' ?> class="form-select w-32 shrink-0 disabled:opacity-60">
       <option value=""><?= esc(lang('Profile.phone_code_short')) ?></option>
       <?php
       $curPhoneCode = ltrim((string) old('phone_country_code', $pPhoneCode), '+');
       foreach (($phoneCodes ?? []) as $pc):
           $pcCode = (string) ($pc['phonecode'] ?? ltrim((string) ($pc['phone_code'] ?? ''), '+'));
           if ($pcCode === '') {
               continue;
           }
       ?>
       <option value="<?= esc($pcCode, 'attr') ?>" <?= $curPhoneCode === $pcCode ? 'selected' : '' ?>>+<?= esc($pcCode) ?> <?= esc((string) ($pc['name'] ?? '')) ?></option>
       <?php endforeach; ?>
      </select>
      <input type="text" name="phone" value="<?= esc((string) old('phone', $pPhone), 'attr') ?>" maxlength="20" <?= $canAct ? '' : 'disabled' ?> class="form-control grow disabled:opacity-60" placeholder="05XXXXXXXXX" />
     </div>
    </div>
    <div class="space-y-1">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.age')) ?></label>
     <input type="number" name="age" value="<?= esc((string) old('age', $pAge), 'attr') ?>" min="1" max="149" <?= $canAct ? '' : 'disabled' ?> class="form-control disabled:opacity-60" placeholder="25" />
    </div>
   </div>
   <?php if ($canAct): ?>
   <div class="flex justify-end pt-4 border-t border-ld">
    <button type="submit" :disabled="profileSubmitting" class="btn disabled:opacity-50"><i :class="profileSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.update_profile')) ?></span></button>
   </div>
   <?php endif; ?>
  </form>
 </div>

 <!-- Dynamic Module Profile Tabs -->
 <?php foreach (($moduleProfileTabs ?? []) as $mTab): if (! empty($mTab['view'])): ?>
 <div x-show="activeTab === '<?= esc((string) $mTab['key'], 'js') ?>'" x-cloak>
  <fieldset <?= ! $canAct ? 'disabled' : '' ?> class="border-0 p-0 m-0 min-w-0">
   <?= $this->setData(['mTab' => $mTab, 'tabData' => $mTab['data'] ?? [], 'user' => $user ?? null, 'profile' => $profile ?? null, 'targetUserId' => (int) (is_object($user) ? ($user->id ?? 0) : ($user['id'] ?? 0)), 'scope' => 'profile', 'isReadOnly' => ! $canAct])->include((string) $mTab['view']) ?>
  </fieldset>
 </div>
 <?php endif; endforeach; ?>

 <?= $this->include("Modules\\Profile\\Views\\{$viewFolder}\\{$subViewFolder}\\security_tab") ?>
</div>

<?= $this->include("Modules\\Profile\\Views\\{$viewFolder}\\{$subViewFolder}\\modals") ?>
<?= $this->include("Modules\\Profile\\Views\\{$viewFolder}\\{$subViewFolder}\\helpers_script") ?>
<?= $this->include("Modules\\Profile\\Views\\{$viewFolder}\\{$subViewFolder}\\script") ?>
</div>
<?php endif; ?>
<?= $this->endSection() ?>
