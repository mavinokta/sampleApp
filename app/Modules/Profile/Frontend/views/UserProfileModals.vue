<script setup>
/**
 * UserProfileModals.vue (Profile Email OTP, Sudo Mode Confirmation, MediaPipe Camera & Confirm Modals)
 *
 * Extracted from `UserProfile.vue` using `<nav class="sub-tab-bar">` and shared `<ConfirmDeleteModal>`.
 */
import ConfirmDeleteModal from '@/components/common/ConfirmDeleteModal.vue'
import { useI18n } from '@/composables/useI18n'

defineProps({
  isEmailModalOpen: { type: Boolean, required: true },
  emailStep: { type: Number, required: true },
  newEmailInput: { type: String, required: true },
  verificationCodeInput: { type: String, required: true },
  emailError: { type: String, required: true },
  emailSuccess: { type: String, required: true },
  emailLoading: { type: Boolean, required: true },
  sudoModalState: { type: Object, required: true },
  isCameraModalOpen: { type: Boolean, required: true },
  cameraModes: { type: Array, required: true },
  cameraActiveMode: { type: String, required: true },
  cameraErrorMsg: { type: String, required: true },
  isLoadingModel: { type: Boolean, required: true },
  isCameraActive: { type: Boolean, required: true },
  faceDetected: { type: Boolean, required: true },
  faceCount: { type: Number, required: true },
  capturedImage: { type: String, default: null },
  uploadedPreview: { type: String, default: null },
  uploadedFaceDetected: { type: Boolean, required: true },
  isCheckingFile: { type: Boolean, required: true },
  cameraSubmitting: { type: Boolean, required: true },
  confirmModalState: { type: Object, required: true },
  bindVideoRef: { type: Function, required: true },
  bindOverlayCanvasRef: { type: Function, required: true },
  bindFileInputRef: { type: Function, required: true }
})

const emit = defineEmits([
  'close-email-modal',
  'update:emailStep',
  'update:newEmailInput',
  'update:verificationCodeInput',
  'clear-email-error',
  'send-email-verification',
  'confirm-email-code',
  'submit-sudo',
  'close-sudo',
  'close-camera-modal',
  'switch-camera-mode',
  'take-snapshot',
  'retake-snapshot',
  'trigger-file-select',
  'file-selected',
  'upload-image',
  'close-confirm'
])

const { t } = useI18n()
</script>

<template>
  <!-- Email Change & Verification Modal -->
  <div v-if="isEmailModalOpen" class="modal-backdrop" @click.self="emit('close-email-modal')">
    <div class="modal-card max-w-md space-y-4">
      <div class="section-header">
        <h3 class="text-base font-bold text-ld flex items-center gap-2"><i class="pi pi-envelope text-primary"></i><span>{{ t('Profile.profile_page.change_email_title') }}</span></h3>
        <button type="button" @click="emit('close-email-modal')" class="text-muted hover:text-ld p-1 cursor-pointer"><i class="pi pi-times"></i></button>
      </div>
      <div v-if="emailError" class="alert-error p-3 text-xs font-semibold">{{ emailError }}</div>
      <div v-if="emailSuccess" class="alert-success p-3 text-xs font-semibold">{{ emailSuccess }}</div>
      <div v-if="emailStep === 1" class="space-y-4">
        <div class="space-y-1.5">
          <label class="form-label text-xs">{{ t('Profile.profile_page.new_email') }} <span class="text-error">*</span></label>
          <input type="email" :value="newEmailInput" @input="emit('update:newEmailInput', $event.target.value)" placeholder="name@example.com" class="form-control font-mono" />
          <p class="text-xs text-muted">{{ t('Profile.profile_page.new_email_hint') }}</p>
        </div>
        <div class="form-actions">
          <button type="button" @click="emit('close-email-modal')" class="btn-outline text-xs">{{ t('App.action.cancel') }}</button>
          <button type="button" @click="emit('send-email-verification')" :disabled="emailLoading" class="btn text-xs"><i :class="emailLoading ? 'pi pi-spin pi-spinner' : 'pi pi-send'" class="text-xs"></i><span>{{ t('Profile.profile_page.send_verification') }}</span></button>
        </div>
      </div>
      <div v-if="emailStep === 2" class="space-y-4">
        <div class="space-y-1.5">
          <label class="form-label text-xs">{{ t('Profile.profile_page.enter_code') }} <span class="text-error">*</span></label>
          <input type="text" :value="verificationCodeInput" @input="emit('update:verificationCodeInput', $event.target.value)" maxlength="10" placeholder="123456" class="form-control text-center text-lg tracking-widest font-mono font-bold" />
          <p class="text-xs text-muted"><b>{{ newEmailInput }}</b> — {{ t('Profile.profile_page.enter_code_hint') }}</p>
        </div>
        <div class="form-actions">
          <button type="button" @click="emit('update:emailStep', 1); emit('update:verificationCodeInput', ''); emit('clear-email-error')" class="btn-outline text-xs">{{ t('Profile.profile_page.back_btn') }}</button>
          <button type="button" @click="emit('confirm-email-code')" :disabled="emailLoading" class="px-5 py-2 rounded-md bg-success hover:bg-successemphasis text-white font-bold text-xs shadow-sm cursor-pointer flex items-center gap-1.5 disabled:opacity-50"><i :class="emailLoading ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Profile.profile_page.confirm_email_code') }}</span></button>
        </div>
      </div>
    </div>
  </div>

  <!-- Sudo Mode Verification Modal (`428 SUDO_REQUIRED`) -->
  <div v-if="sudoModalState.isOpen" class="modal-backdrop" @click.self="emit('close-sudo')">
    <div class="modal-card max-w-md space-y-4">
      <div class="section-header">
        <h3 class="text-base font-bold text-ld flex items-center gap-2"><i class="pi pi-shield text-warning"></i><span>{{ t('Profile.sudo_title') }}</span></h3>
        <button type="button" @click="emit('close-sudo')" class="text-muted hover:text-ld p-1 cursor-pointer"><i class="pi pi-times"></i></button>
      </div>
      <p class="text-xs text-muted">{{ t('Profile.sudo_desc') }}</p>
      <div v-if="sudoModalState.error" class="alert-error p-3 text-xs font-semibold">{{ sudoModalState.error }}</div>
      <form @submit.prevent="emit('submit-sudo')" class="space-y-4">
        <div class="space-y-1.5">
          <label class="form-label text-xs">{{ t('Profile.sudo_password_label') }} <span class="text-error">*</span></label>
          <input type="password" v-model="sudoModalState.password" class="form-control" required />
        </div>
        <div class="form-actions">
          <button type="button" @click="emit('close-sudo')" class="btn-outline text-xs">{{ t('App.action.cancel') }}</button>
          <button type="submit" :disabled="sudoModalState.submitting" class="btn text-xs"><i :class="sudoModalState.submitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i><span>{{ t('Profile.sudo_confirm_btn') }}</span></button>
        </div>
      </form>
    </div>
  </div>

  <!-- Inline Camera & File Avatar Upload Modal with MediaPipe Face Detection -->
  <div v-if="isCameraModalOpen" class="modal-backdrop">
    <div class="modal-card max-w-xl p-0 overflow-hidden flex flex-col max-h-[90vh]">
      <div class="flex items-center justify-between px-6 py-4 border-b border-ld">
        <div class="flex items-center gap-2.5"><div class="section-icon-box"><i class="pi pi-camera text-base"></i></div><div><h3 class="text-base font-bold text-ld">{{ t('Profile.camera_modal.title') }}</h3><p class="text-xs text-muted">{{ t('Profile.camera_modal.subtitle') }}</p></div></div>
        <button @click="emit('close-camera-modal')" type="button" class="text-muted hover:text-ld p-1.5 cursor-pointer"><i class="pi pi-times text-sm"></i></button>
      </div>
      <nav class="sub-tab-bar px-6 pt-3">
        <button v-for="cm in cameraModes" :key="cm.key" type="button" @click="emit('switch-camera-mode', cm.key)" :class="[cameraActiveMode === cm.key ? 'sub-tab-item-active' : '', 'sub-tab-item']"><i :class="[cm.icon, 'text-xs']"></i><span>{{ cm.label }}</span></button>
      </nav>
      <div class="p-6 overflow-y-auto space-y-4 flex-1">
        <div v-if="cameraErrorMsg" class="alert-error p-3 text-xs font-semibold items-center gap-2"><i class="pi pi-exclamation-circle text-sm shrink-0"></i><span>{{ cameraErrorMsg }}</span></div>
        <div v-if="cameraActiveMode === 'camera'" class="space-y-4">
          <div class="relative rounded-2xl overflow-hidden bg-dark aspect-video flex items-center justify-center border border-ld">
            <div v-if="isLoadingModel" class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-dark/80 z-20"><i class="pi pi-spin pi-spinner text-primary text-2xl"></i><p class="text-xs font-medium text-white">{{ t('Profile.camera_modal.loading_model') }}</p></div>
            <video v-show="!capturedImage && isCameraActive" :ref="bindVideoRef" autoplay playsinline muted class="w-full h-full object-cover scale-x-[-1]"></video>
            <canvas v-show="!capturedImage && isCameraActive" :ref="bindOverlayCanvasRef" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>
            <img v-if="capturedImage" :src="capturedImage" :alt="t('Profile.camera_modal.captured_alt')" class="w-full h-full object-cover" />
            <div v-if="isCameraActive && !capturedImage && !isLoadingModel" class="absolute top-3 left-3 flex items-center gap-2 z-10"><span :class="[faceDetected ? 'bg-success/90 text-white border-success animate-pulse' : 'bg-error/90 text-white border-error', 'px-3 py-1.5 rounded-full text-xs font-bold backdrop-blur-md border shadow-sm flex items-center gap-1.5']"><i :class="faceDetected ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" class="text-xs"></i><span>{{ faceDetected ? t('Profile.camera_modal.face_detected') : t('Profile.camera_modal.look_at_camera') }}</span></span><span v-if="faceCount > 0" class="px-2.5 py-1 rounded-full text-xs font-bold bg-dark/70 text-white">{{ faceCount }} {{ t('Profile.camera_modal.face_count_unit') }}</span></div>
          </div>
          <div class="flex items-center justify-center gap-3">
            <button v-if="!capturedImage" type="button" @click="emit('take-snapshot')" :disabled="!faceDetected || !isCameraActive || cameraSubmitting" :class="[faceDetected && isCameraActive && !cameraSubmitting ? 'bg-primary hover:bg-primaryemphasis text-white hover:scale-105 cursor-pointer' : 'bg-lightgray dark:bg-dark text-muted cursor-not-allowed shadow-none', 'px-6 py-2.5 rounded-md font-semibold text-sm transition-all shadow-md flex items-center gap-2']"><i class="pi pi-camera"></i><span>{{ t('Profile.camera_modal.btn_capture') }}</span></button>
            <button v-if="capturedImage" type="button" @click="emit('retake-snapshot')" :disabled="cameraSubmitting" class="btn-outline text-xs"><i class="pi pi-refresh"></i><span>{{ t('Profile.camera_modal.btn_retake') }}</span></button>
            <button v-if="capturedImage" type="button" @click="emit('upload-image')" :disabled="cameraSubmitting" class="px-6 py-2.5 rounded-md bg-success hover:bg-successemphasis text-white font-semibold text-sm transition-all shadow-md disabled:opacity-40 flex items-center gap-2 cursor-pointer"><i :class="cameraSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'"></i><span>{{ t('Profile.camera_modal.btn_use_and_save') }}</span></button>
          </div>
        </div>
        <div v-else class="space-y-4">
          <div @click="emit('trigger-file-select')" class="border-2 border-dashed border-ld hover:border-primary rounded-2xl p-8 text-center cursor-pointer transition-colors bg-lightgray/50 dark:bg-darkgray/30">
            <input :ref="bindFileInputRef" type="file" accept="image/jpeg,image/png,image/jpg,image/webp" class="hidden" @change="emit('file-selected', $event)" />
            <div v-if="!uploadedPreview" class="space-y-3"><div class="section-icon-box w-12 h-12 mx-auto text-xl"><i class="pi pi-cloud-upload"></i></div><div><p class="text-sm font-semibold text-ld">{{ t('Profile.camera_modal.choose_from_pc') }}</p><p class="text-xs text-muted mt-1">{{ t('Profile.camera_modal.file_format_hint') }}</p></div></div>
            <div v-else class="space-y-4"><div class="w-40 h-40 rounded-full overflow-hidden mx-auto border-4 border-ld shadow-sm"><img :src="uploadedPreview" :alt="t('Profile.camera_modal.preview_alt')" class="w-full h-full object-cover" /></div><div class="flex items-center justify-center"><span v-if="uploadedFaceDetected" class="px-3 py-1.5 rounded-full text-xs font-bold bg-lightsuccess dark:bg-darksuccess text-successemphasis dark:text-success border border-success/30 flex items-center gap-1.5"><i class="pi pi-check-circle"></i><span>{{ t('Profile.camera_modal.face_verified') }}</span></span><span v-else-if="isCheckingFile" class="px-3 py-1.5 rounded-full text-xs font-bold bg-lightwarning dark:bg-darkwarning text-warningemphasis dark:text-warning border border-warning/30 flex items-center gap-1.5"><i class="pi pi-spin pi-spinner"></i><span>{{ t('Profile.camera_modal.checking_face') }}</span></span><span v-else class="px-3 py-1.5 rounded-full text-xs font-bold bg-lighterror dark:bg-darkerror text-erroremphasis dark:text-error border border-error/30 flex items-center gap-1.5"><i class="pi pi-exclamation-triangle"></i><span>{{ t('Profile.camera_modal.no_face_in_file') }}</span></span></div></div>
          </div>
          <div v-if="uploadedPreview" class="flex items-center justify-center gap-3"><button type="button" @click="emit('trigger-file-select')" class="btn-outline text-xs">{{ t('Profile.camera_modal.choose_different_image') }}</button><button type="button" @click="emit('upload-image')" :disabled="!uploadedFaceDetected || cameraSubmitting" class="px-6 py-2.5 rounded-md bg-success hover:bg-successemphasis text-white font-semibold text-sm transition-all shadow-md disabled:opacity-40 flex items-center gap-2 cursor-pointer"><i :class="cameraSubmitting ? 'pi pi-spin pi-spinner' : 'pi pi-check'"></i><span>{{ t('Profile.camera_modal.btn_save') }}</span></button></div>
        </div>
      </div>
      <div class="flex items-center justify-between px-6 py-3 border-t border-ld bg-lightgray/50 dark:bg-darkgray/30 text-xs text-muted"><div class="flex items-center gap-1.5"><i class="pi pi-shield text-primary"></i><span>{{ t('Profile.camera_modal.footer_ai_badge') }}</span></div><button @click="emit('close-camera-modal')" type="button" class="btn-outline text-xs">{{ t('Profile.camera_modal.btn_close') }}</button></div>
    </div>
  </div>

  <ConfirmDeleteModal :isOpen="confirmModalState.isOpen" :title="confirmModalState.title" :description="confirmModalState.description" @close="emit('close-confirm')" @confirm="confirmModalState.onConfirm && confirmModalState.onConfirm()" />
</template>
