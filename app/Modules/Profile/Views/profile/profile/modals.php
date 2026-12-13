<?php
/**
 * ============================================================================
 * Profile — Camera/File Upload, Email Change OTP & Sudo Modals (`modals.php`)
 * ============================================================================
 * - Included By : `Modules\Profile\Views\profile\profile\index`
 * - Parity With : `Frontend/views/UserProfileModals.vue`
 *
 * @var \CodeIgniter\View\View $this
 */
?>
<!-- Camera / Photo Change, Sudo Confirmation & Email Verification Modals -->
<div x-show="isCameraModalOpen || isEmailModalOpen || isSudoModalOpen" x-cloak @keydown.escape.window="handleEscapeKey()">
 <div x-show="isCameraModalOpen" class="modal-backdrop" x-transition x-cloak @click.away="closeCameraModal()">
  <div class="modal-card max-w-xl p-0 overflow-hidden flex flex-col max-h-[90vh]" role="dialog" aria-modal="true">
   <div class="flex items-center justify-between px-6 py-4 border-b border-ld">
    <div class="flex items-center gap-2.5">
     <div class="section-icon-box"><i class="pi pi-camera text-base"></i></div>
     <div>
      <h3 class="text-base font-bold text-ld"><?= esc(lang('Profile.camera_modal.title')) ?></h3>
      <p class="text-xs text-muted"><?= esc(lang('Profile.camera_modal.subtitle')) ?></p>
     </div>
    </div>
    <button type="button" @click="closeCameraModal()" class="text-muted hover:text-ld p-1.5 cursor-pointer" aria-label="<?= esc(lang('App.action.cancel'), 'attr') ?>"><i class="pi pi-times text-sm"></i></button>
   </div>
   <nav class="sub-tab-bar px-6 pt-3">
    <button type="button" @click="switchCameraTab('camera')" :class="cameraMode === 'camera' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><i class="pi pi-video text-xs"></i><span><?= esc(lang('Profile.camera_modal.tab_camera')) ?></span></button>
    <button type="button" @click="switchCameraTab('upload')" :class="cameraMode === 'upload' ? 'sub-tab-item-active' : ''" class="sub-tab-item"><i class="pi pi-upload text-xs"></i><span><?= esc(lang('Profile.camera_modal.tab_upload')) ?></span></button>
   </nav>
   <form action="<?= esc(site_url('/profile/updateProfileImage'), 'attr') ?>" method="post" enctype="multipart/form-data" @submit="if (avatarSubmitting || uploadFileError) { $event.preventDefault(); return; } avatarSubmitting = true" class="p-6 space-y-4 overflow-y-auto">
    <?= csrf_field(); ?>
    <div x-show="cameraMode === 'camera'" class="space-y-3">
     <div x-show="!useWebcam" class="alert-warning text-xs font-semibold">
      <i class="pi pi-exclamation-triangle text-sm shrink-0"></i>
      <span><?= esc(lang('Profile.camera_modal.err_camera_access')) ?></span>
     </div>
     <div x-show="useWebcam" class="space-y-3">
      <div class="relative rounded-2xl overflow-hidden bg-dark aspect-video flex items-center justify-center border border-ld">
       <video x-ref="webcamVideo" autoplay playsinline muted class="w-full h-full object-cover"></video>
       <img x-show="capturedPhoto" :src="capturedPhoto" alt="<?= esc(lang('Profile.profile_page.upload_modal_title'), 'attr') ?>" class="absolute inset-0 w-full h-full object-cover" />
      </div>
      <input type="hidden" name="webcam_image" :value="capturedPhoto" />
      <div class="flex items-center justify-center gap-2.5">
       <button type="button" x-show="!capturedPhoto" @click="takeSnapshot()" class="btn text-xs"><i class="pi pi-camera text-xs"></i><span><?= esc(lang('Profile.camera_modal.btn_capture')) ?></span></button>
       <button type="button" x-show="capturedPhoto" @click="capturedPhoto = null" class="btn-outline text-xs"><i class="pi pi-refresh text-xs"></i><span><?= esc(lang('Profile.camera_modal.btn_retake')) ?></span></button>
      </div>
     </div>
    </div>
    <div x-show="cameraMode === 'upload'" class="space-y-3">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.or_choose_file')) ?></label>
     <input type="file" name="image" @change="handleHtmlFileSelect($event)" accept="image/jpeg,image/png,image/webp" class="w-full text-xs text-muted file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-lightprimary file:text-primary" />
     <div x-show="uploadFileError" x-text="uploadFileError" class="alert-error p-2.5 text-xs font-semibold"></div>
     <div x-show="uploadPreviewUrl" class="flex justify-center pt-1">
      <div class="w-28 h-28 rounded-full overflow-hidden border-2 border-ld shadow-xs">
       <img :src="uploadPreviewUrl" alt="<?= esc(lang('Profile.camera_modal.preview_alt'), 'attr') ?>" class="w-full h-full object-cover" />
      </div>
     </div>
     <p class="text-xs text-muted"><?= esc(lang('Profile.camera_modal.file_format_hint')) ?></p>
    </div>
    <div class="form-actions pt-4 border-t border-ld">
     <button type="button" @click="closeCameraModal()" class="btn-outline text-xs"><?= esc(lang('App.action.cancel')) ?></button>
     <button type="submit" :disabled="avatarSubmitting || !!uploadFileError" class="btn text-xs disabled:opacity-50"><i :class="avatarSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.save_photo')) ?></span></button>
    </div>
   </form>
  </div>
 </div>

 <div x-show="isEmailModalOpen" class="modal-backdrop" x-transition x-cloak @click.away="isEmailModalOpen = false">
  <div class="modal-card max-w-md space-y-4" role="dialog" aria-modal="true">
   <div class="section-header">
    <h3 class="text-base font-bold text-ld flex items-center gap-2"><i class="pi pi-envelope text-primary"></i><span><?= esc(lang('Profile.profile_page.change_email_title')) ?></span></h3>
    <button type="button" @click="isEmailModalOpen = false" class="text-muted hover:text-ld p-1 cursor-pointer" aria-label="<?= esc(lang('App.action.cancel'), 'attr') ?>"><i class="pi pi-times"></i></button>
   </div>
   <div x-show="emailError" x-text="emailError" class="alert-error p-3 text-xs font-semibold"></div>
   <div x-show="emailSuccess" x-text="emailSuccess" class="alert-success p-3 text-xs font-semibold"></div>
   <div x-show="emailStep === 1" class="space-y-4">
    <div class="space-y-1.5">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.new_email')) ?> <span class="text-error">*</span></label>
     <input type="email" x-model="newEmailInput" maxlength="254" placeholder="name@example.com" class="form-control font-mono" />
     <p class="text-xs text-muted"><?= esc(lang('Profile.profile_page.new_email_hint')) ?></p>
    </div>
    <div class="form-actions pt-2 border-t border-ld">
     <button type="button" @click="isEmailModalOpen = false" class="btn-outline text-xs"><?= esc(lang('App.action.cancel')) ?></button>
     <button type="button" @click="sendEmailVerification()" :disabled="emailLoading" class="btn text-xs"><i :class="emailLoading ? 'pi pi-spin pi-spinner' : 'pi pi-send'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.send_verification')) ?></span></button>
    </div>
   </div>
   <div x-show="emailStep === 2" class="space-y-4">
    <div class="space-y-1.5">
     <label class="form-label text-xs"><?= esc(lang('Profile.profile_page.enter_code')) ?> <span class="text-error">*</span></label>
     <input type="text" x-model="verificationCodeInput" maxlength="10" placeholder="123456" class="form-control text-center text-lg tracking-widest font-mono font-bold" />
     <p class="text-xs text-muted"><b x-text="newEmailInput"></b> — <?= esc(lang('Profile.profile_page.enter_code_hint')) ?></p>
    </div>
    <div class="form-actions pt-2 border-t border-ld">
     <button type="button" @click="emailStep = 1; verificationCodeInput = ''; emailError = '';" class="btn-outline text-xs"><?= esc(lang('Profile.profile_page.back_btn')) ?></button>
     <button type="button" @click="confirmEmailCode()" :disabled="emailLoading" class="btn text-xs disabled:opacity-50"><i :class="emailLoading ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.profile_page.confirm_email_code')) ?></span></button>
    </div>
   </div>
  </div>
 </div>

 <!-- Sudo Mode Confirmation Modal (`428 SUDO_REQUIRED`) -->
 <div x-show="isSudoModalOpen" class="modal-backdrop" x-transition x-cloak @click.away="isSudoModalOpen = false">
  <div class="modal-card max-w-md space-y-4" role="dialog" aria-modal="true">
   <div class="section-header">
    <h3 class="text-base font-bold text-ld flex items-center gap-2"><i class="pi pi-shield text-warning"></i><span><?= esc(lang('Profile.sudo_title')) ?></span></h3>
    <button type="button" @click="isSudoModalOpen = false" class="text-muted hover:text-ld p-1 cursor-pointer" aria-label="<?= esc(lang('App.action.cancel'), 'attr') ?>"><i class="pi pi-times"></i></button>
   </div>
   <p class="text-xs text-muted"><?= esc(lang('Profile.sudo_desc')) ?></p>
   <div x-show="sudoError" x-text="sudoError" class="alert-error p-3 text-xs font-semibold"></div>
   <form @submit.prevent="submitSudoConfirmation()" class="space-y-4">
    <div class="space-y-1.5">
     <label class="form-label text-xs"><?= esc(lang('Profile.sudo_password_label')) ?> <span class="text-error">*</span></label>
     <input type="password" x-model="sudoPasswordInput" maxlength="255" class="form-control" required />
    </div>
    <div class="form-actions pt-2 border-t border-ld">
     <button type="button" @click="isSudoModalOpen = false" class="btn-outline text-xs"><?= esc(lang('App.action.cancel')) ?></button>
     <button type="submit" :disabled="sudoSubmitting" class="btn text-xs"><i :class="sudoSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span><?= esc(lang('Profile.sudo_confirm_btn')) ?></span></button>
    </div>
   </form>
  </div>
 </div>
</div>
