/**
 * profileApi.js (Profile Module Central Endpoint Map & MediaPipe Face Detection Helpers)
 *
 * All `/profile/...` URLs and MediaPipe/WebRTC canvas utilities are managed from a single location.
 */
import { FaceDetector } from '@mediapipe/tasks-vision'
import visionWasmLoaderUrl from '@mediapipe/tasks-vision/wasm/vision_wasm_internal.js?url'
import visionWasmBinaryUrl from '@mediapipe/tasks-vision/wasm/vision_wasm_internal.wasm?url'

const enc = (v) => encodeURIComponent(String(v))

export const PROFILE_API = {
  page: '/profile',
  csrf: '/profile/csrf',
  data: '/profile/api/data',
  update: '/profile/update',
  updateImage: '/profile/updateProfileImage',
  changePassword: '/profile/changePassword',
  requestEmailChange: '/profile/requestEmailChange',
  verifyEmail: '/profile/verifyEmail',
  verifyEmailToken: (token) => `/profile/verify-email/${enc(token)}`,
  googleConnect: '/profile/google/connect',
  googleDisconnect: '/profile/google/disconnect',
  exportData: '/profile/exportData',
  toggleMarketingConsent: '/profile/toggleMarketingConsent',
  revokeSessions: '/profile/revokeSessions',
  revokeDevice: '/profile/revokeDevice',
  deleteAccount: '/profile/deleteAccount',
  countries: '/profile/countries',
  cities: (countryCode) => `/profile/cities/${enc(countryCode)}`,
  states: (countryCode) => `/profile/states/${enc(countryCode)}`,
  moduleTab: (tabKey) => `/profile/module-tab/${enc(tabKey)}`
}

export const profileStateCache = {
  data: null
}

let sharedFaceDetector = null

/**
 * Lazily initializes and returns the singleton MediaPipe FaceDetector instance.
 *
 * @returns {Promise<FaceDetector>} Initialized FaceDetector instance
 */
export async function getMediaPipeFaceDetector() {
  if (sharedFaceDetector) {
    return sharedFaceDetector
  }
  const vision = {
    wasmLoaderPath: visionWasmLoaderUrl,
    wasmBinaryPath: visionWasmBinaryUrl
  }
  sharedFaceDetector = await FaceDetector.createFromOptions(vision, {
    baseOptions: {
      modelAssetPath:
        'https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite',
      delegate: 'GPU'
    },
    runningMode: 'VIDEO'
  })
  return sharedFaceDetector
}

/**
 * Renders green bounding boxes for detected faces onto the overlay canvas.
 *
 * @param {HTMLCanvasElement|null} canvas     Overlay canvas element
 * @param {HTMLVideoElement|null}  video      Source webcam video element
 * @param {object|null}            detections MediaPipe detections result
 * @returns {void}
 */
export function drawFaceDetectionsOnCanvas(canvas, video, detections) {
  if (!canvas || !video) {
    return
  }
  canvas.width = video.clientWidth
  canvas.height = video.clientHeight
  const ctx = canvas.getContext('2d')
  ctx.clearRect(0, 0, canvas.width, canvas.height)
  if (!detections?.detections || detections.detections.length === 0) {
    return
  }

  const scaleX = canvas.width / video.videoWidth
  const scaleY = canvas.height / video.videoHeight

  detections.detections.forEach((det) => {
    const box = det.boundingBox
    if (box) {
      const x = box.originX * scaleX
      const y = box.originY * scaleY
      const w = box.width * scaleX
      const h = box.height * scaleY
      ctx.strokeStyle = '#10B981'
      ctx.lineWidth = 3
      ctx.strokeRect(x, y, w, h)
      ctx.fillStyle = '#10B981'
      ctx.fillRect(x - 2, y - 2, 8, 8)
      ctx.fillRect(x + w - 6, y - 2, 8, 8)
      ctx.fillRect(x - 2, y + h - 6, 8, 8)
      ctx.fillRect(x + w - 6, y + h - 6, 8, 8)
    }
  })
}

/**
 * Captures a horizontally mirrored JPEG snapshot from a video element.
 *
 * @param {HTMLVideoElement}        video       Active webcam video element
 * @param {(blob: Blob|null)=>void} onBlobReady Callback invoked once JPEG blob is ready
 * @returns {string} Base64 JPEG data URL preview
 */
export function captureMirroredVideoSnapshot(video, onBlobReady) {
  const canvas = document.createElement('canvas')
  canvas.width = video.videoWidth
  canvas.height = video.videoHeight
  const ctx = canvas.getContext('2d')
  ctx.translate(canvas.width, 0)
  ctx.scale(-1, 1)
  ctx.drawImage(video, 0, 0, canvas.width, canvas.height)
  const dataUrl = canvas.toDataURL('image/jpeg', 0.92)
  canvas.toBlob((blob) => onBlobReady(blob), 'image/jpeg', 0.92)
  return dataUrl
}

/**
 * Verifies whether an uploaded image URL contains at least one human face.
 *
 * @param {string} imageUrl Object/data URL of candidate image
 * @returns {Promise<boolean>} True if at least one face was detected
 */
export async function verifyFaceInImageUrl(imageUrl) {
  const detector = await getMediaPipeFaceDetector()
  return new Promise((resolve) => {
    const img = new Image()
    img.src = imageUrl
    img.onload = async () => {
      try {
        if (detector) {
          await detector.setOptions({ runningMode: 'IMAGE' })
          const detections = detector.detect(img)
          const hasFace = Boolean(detections.detections && detections.detections.length > 0)
          await detector.setOptions({ runningMode: 'VIDEO' })
          resolve(hasFace)
        } else {
          resolve(true)
        }
      } catch {
        resolve(true)
      }
    }
    img.onerror = () => resolve(false)
  })
}

/**
 * Creates a FormData instance from a plain key/value object.
 *
 * @param {Record<string, any>} fieldsObj Key/value map to append
 * @returns {FormData} Populated FormData payload
 */
export function toProfileFormData(fieldsObj = {}) {
  const fd = new FormData()
  Object.entries(fieldsObj).forEach(([k, v]) => {
    if (v !== undefined) {
      fd.append(k, v ?? '')
    }
  })
  return fd
}

/**
 * Synchronizes reactive profile refs into `profileStateCache.data`.
 *
 * @param {Record<string, any>} refs Profile reactive ref bundle
 * @returns {void}
 */
export function syncProfileMemoryCache(refs) {
  profileStateCache.data = {
    profile: { ...refs.profile.value },
    user: { ...refs.user.value },
    userEmail: refs.userEmail.value,
    google: { ...refs.google.value },
    allCountries: refs.allCountries.value,
    cities: refs.cities.value,
    phoneCodes: refs.phoneCodes ? refs.phoneCodes.value : [],
    genderOptions: refs.genderOptions.value,
    moduleProfileTabs: refs.moduleProfileTabs.value,
    auditHistory: refs.auditHistory.value,
    loginHistory: refs.loginHistory.value,
    activeDevices: refs.activeDevices.value,
    rememberTokenCount: refs.rememberTokenCount.value,
    marketingConsent: refs.marketingConsent.value,
    canAction: refs.canAction ? Boolean(refs.canAction.value) : false,
    canViewDetails: refs.canViewDetails ? Boolean(refs.canViewDetails.value) : false,
    isSuperAdmin: refs.isSuperAdmin.value,
    isMagicLogin: refs.isMagicLogin ? refs.isMagicLogin.value : false,
    hasLocalPassword: refs.hasLocalPassword ? refs.hasLocalPassword.value : true,
    googleOAuthConfigured: refs.googleOAuthConfigured ? Boolean(refs.googleOAuthConfigured.value) : false,
    pendingVerifyToken: refs.pendingVerifyToken ? refs.pendingVerifyToken.value : ''
  }
}

/**
 * Applies a fresh `/profile/api/data` response into reactive profile refs while preserving dirty edits.
 *
 * @param {Record<string, any>}                        refs    Profile reactive ref bundle
 * @param {Record<string, any>}                        data    Parsed JSON response from `/profile/api/data`
 * @param {{ isProfileDirty?: boolean, dirtyModuleTabKeys?: Set<string> }} [options={}] Dirty-state preservation flags
 * @returns {void}
 */
export function applyProfileApiData(refs, data, options = {}) {
  if (!data?.success) {
    return
  }
  if (data.profile && !options.isProfileDirty) {
    refs.profile.value = {
      ...data.profile,
      country: data.profile.country || 'TR',
      phone_country_code: String(data.profile.phone_country_code ?? '').replace(/^\+/, '')
    }
    refs.expectedUpdatedAt.value = data.profile.updated_at || ''
  }
  if (data.userEmail !== undefined) {
    refs.userEmail.value = data.userEmail
    refs.user.value.email = data.userEmail
  }
  if (data.google) {
    refs.google.value = data.google
  }
  if (Array.isArray(data.allCountries) && data.allCountries.length) {
    refs.allCountries.value = data.allCountries
  }
  if (Array.isArray(data.cities) && data.cities.length && !options.isProfileDirty) {
    refs.cities.value = data.cities
  }
  if (Array.isArray(data.phoneCodes) && data.phoneCodes.length) {
    refs.phoneCodes.value = data.phoneCodes
  }
  if (Array.isArray(data.genderOptions) && data.genderOptions.length) {
    refs.genderOptions.value = data.genderOptions
  }
  if (Array.isArray(data.auditHistory)) {
    refs.auditHistory.value = data.auditHistory
  }
  if (Array.isArray(data.loginHistory)) {
    refs.loginHistory.value = data.loginHistory
  }
  if (Array.isArray(data.activeDevices)) {
    refs.activeDevices.value = data.activeDevices
  }
  if (data.rememberTokenCount !== undefined) {
    refs.rememberTokenCount.value = Number(data.rememberTokenCount || 0)
  }
  if (data.marketingConsent !== undefined) {
    refs.marketingConsent.value = Boolean(data.marketingConsent)
  }
  if (data.canAction !== undefined && refs.canAction) {
    refs.canAction.value = Boolean(data.canAction)
  }
  if (data.canViewDetails !== undefined && refs.canViewDetails) {
    refs.canViewDetails.value = Boolean(data.canViewDetails)
  }
  if (data.isSuperAdmin !== undefined) {
    refs.isSuperAdmin.value = Boolean(data.isSuperAdmin)
  }
  if (data.isMagicLogin !== undefined && refs.isMagicLogin) {
    refs.isMagicLogin.value = Boolean(data.isMagicLogin)
  }
  if (data.hasLocalPassword !== undefined && refs.hasLocalPassword) {
    refs.hasLocalPassword.value = Boolean(data.hasLocalPassword)
  }
  if (data.googleOAuthConfigured !== undefined && refs.googleOAuthConfigured) {
    refs.googleOAuthConfigured.value = Boolean(data.googleOAuthConfigured)
  }
  if (data.pendingVerifyToken && refs.pendingVerifyToken && !refs.pendingVerifyToken.value) {
    refs.pendingVerifyToken.value = String(data.pendingVerifyToken)
  }
  if (Array.isArray(data.moduleProfileTabs)) {
    const dirtyTabs = options.dirtyModuleTabKeys || new Set()
    const prevByKey = new Map((refs.moduleProfileTabs.value || []).map((tab) => [tab.key, tab]))
    refs.moduleProfileTabs.value = data.moduleProfileTabs.map((tab) => {
      if (dirtyTabs.has(tab.key) && prevByKey.has(tab.key)) {
        return { ...tab, values: { ...(prevByKey.get(tab.key).values || {}) } }
      }
      return { ...tab, values: { ...(tab.values || {}) } }
    })
  }
  syncProfileMemoryCache(refs)
}

/**
 * Resolves a valid top-level Profile tab identifier against discovered module tabs.
 *
 * @param {string}                  candidateTab Requested tab query value
 * @param {Array<Record<string, any>>} moduleTabs Discovered module profile tabs
 * @returns {string} Safe active tab key (`profile`, `security`, or a registered module tab key)
 */
export function resolveValidProfileTab(candidateTab, moduleTabs = []) {
  const valid = new Set(['profile', 'security', ...(moduleTabs || []).map((tab) => tab.key).filter(Boolean)])
  return valid.has(candidateTab) ? candidateTab : 'profile'
}

/**
 * Builds the FormData payload for updating the user's personal profile.
 *
 * @param {Record<string, any>} prof              Profile object
 * @param {string}              expectedUpdatedAt Optimistic locking timestamp
 * @returns {FormData}
 */
export function buildProfileUpdateFormData(prof, expectedUpdatedAt) {
  return toProfileFormData({
    first_name: prof.first_name,
    last_name: prof.last_name,
    gender: prof.gender,
    country: prof.country || 'TR',
    city: prof.city,
    nationality: prof.nationality,
    phone_country_code: prof.phone_country_code,
    phone: prof.phone,
    age: prof.age,
    expectedUpdatedAt: expectedUpdatedAt || undefined
  })
}

/**
 * Applies a saved avatar response to profile refs and synchronizes cache.
 *
 * @param {Record<string, any>} refs Profile reactive ref bundle
 * @param {Record<string, any>} data Upload response payload
 * @returns {boolean}
 */
export function applyProfilePhotoSaved(refs, data) {
  if (!data?.image) {
    return false
  }
  refs.profile.value.image = data.image
  refs.profile.value.profileImageUrl = data.imagePath || `/uploads/profile/${data.image}`
  refs.profile.value.profileThumbUrl = data.thumbPath || data.imagePath || `/uploads/profile/${data.image}`
  if (data.updated_at) {
    refs.profile.value.updated_at = data.updated_at
    refs.expectedUpdatedAt.value = data.updated_at
  }
  if (Array.isArray(data.auditHistory)) {
    refs.auditHistory.value = data.auditHistory
  }
  syncProfileMemoryCache(refs)
  return true
}

/**
 * Applies a saved module tab payload to `moduleProfileTabs` and synchronizes cache.
 *
 * @param {Record<string, any>} refs    Profile reactive ref bundle
 * @param {Record<string, any>} payload Saved module tab payload
 * @returns {void}
 */
export function applyProfileModuleTabSaved(refs, payload) {
  const tabObj = refs.moduleProfileTabs.value.find((tab) => tab.key === payload.tabKey)
  if (tabObj) {
    if (payload.values) {
      tabObj.values = { ...tabObj.values, ...payload.values }
      if (tabObj.data) {
        tabObj.data.values = { ...(tabObj.data.values || {}), ...payload.values }
      }
    }
    if (payload.data) {
      tabObj.data = { ...(tabObj.data || {}), ...payload.data }
    }
    if (payload.headerBadge !== undefined) {
      tabObj.headerBadge = payload.headerBadge
    }
  }
  syncProfileMemoryCache(refs)
}

/**
 * Resolves the localized gender option label.
 *
 * @param {Record<string, any>|null} opt        Gender option item
 * @param {string}                   localeCode Active locale (`tr`, `en`, or `de`)
 * @returns {string}
 */
export function resolveProfileGenderLabel(opt, localeCode = 'tr') {
  if (!opt) {
    return ''
  }
  if (typeof opt.name === 'object' && opt.name !== null) {
    return opt.name[localeCode] || opt.name.tr || opt.name.en || opt.name.de || opt.code
  }
  return opt.name || opt.code
}

/**
 * Creates the MediaPipe WebRTC camera & file avatar upload controller for UserProfile.vue.
 *
 * @param {Record<string, any>}              refs         Camera modal reactive refs
 * @param {Function}                         nextTick     Vue nextTick scheduler
 * @param {import('axios').AxiosInstance}    profileHttp  CSRF-protected Axios instance
 * @param {(key: string) => string}          t            i18n translator function
 * @param {(data: Record<string, any>) => void} onPhotoSaved Callback executed on successful upload
 * @returns {Record<string, Function>} Camera and upload controller methods
 */
export function createProfileCameraController(refs, nextTick, profileHttp, t, onPhotoSaved) {
  let faceDetector = null
  let mediaStream = null
  let animFrameId = null

  const initMediaPipe = async () => {
    if (faceDetector) {
      return
    }
    refs.isLoadingModel.value = true
    refs.cameraErrorMsg.value = ''
    try {
      faceDetector = await getMediaPipeFaceDetector()
    } catch {
      refs.cameraErrorMsg.value = t('Profile.camera_modal.err_model_load')
    } finally {
      refs.isLoadingModel.value = false
    }
  }

  const stopCamera = () => {
    if (animFrameId) {
      cancelAnimationFrame(animFrameId)
      animFrameId = null
    }
    if (mediaStream) {
      mediaStream.getTracks().forEach((tr) => tr.stop())
      mediaStream = null
    }
    if (refs.videoRef.value) {
      refs.videoRef.value.srcObject = null
    }
    refs.isCameraActive.value = false
    refs.faceDetected.value = false
    refs.faceCount.value = 0
  }

  const startDetectionLoop = () => {
    const detect = () => {
      if (refs.isCameraActive.value && refs.videoRef.value && refs.videoRef.value.readyState >= 2 && faceDetector) {
        try {
          const detections = faceDetector.detectForVideo(refs.videoRef.value, performance.now())
          const count = detections.detections ? detections.detections.length : 0
          refs.faceCount.value = count
          refs.faceDetected.value = count > 0
          drawFaceDetectionsOnCanvas(refs.overlayCanvasRef.value, refs.videoRef.value, detections)
        } catch {
          // Ignore single-frame detection errors
        }
      }
      if (refs.isCameraActive.value && !refs.capturedImage.value) {
        animFrameId = requestAnimationFrame(detect)
      }
    }
    detect()
  }

  const startCamera = async () => {
    refs.cameraErrorMsg.value = ''
    refs.capturedImage.value = null
    refs.capturedBlob.value = null
    await initMediaPipe()
    try {
      mediaStream = await navigator.mediaDevices.getUserMedia({
        video: { width: { ideal: 1280 }, height: { ideal: 720 }, facingMode: 'user' },
        audio: false
      })
      await nextTick()
      if (refs.videoRef.value) {
        refs.videoRef.value.srcObject = mediaStream
        await refs.videoRef.value.play()
        refs.isCameraActive.value = true
        startDetectionLoop()
      }
    } catch {
      refs.cameraErrorMsg.value = t('Profile.camera_modal.err_camera_access')
      refs.isCameraActive.value = false
    }
  }

  const openCameraModal = () => {
    refs.isCameraModalOpen.value = true
    refs.cameraActiveMode.value = 'camera'
    startCamera()
  }

  const closeCameraModal = () => {
    stopCamera()
    refs.capturedImage.value = null
    refs.capturedBlob.value = null
    if (refs.uploadedPreview.value) {
      URL.revokeObjectURL(refs.uploadedPreview.value)
      refs.uploadedPreview.value = null
    }
    refs.selectedFile.value = null
    refs.cameraErrorMsg.value = ''
    refs.isCameraModalOpen.value = false
  }

  const takeSnapshot = () => {
    if (!refs.videoRef.value || !refs.isCameraActive.value) {
      return
    }
    refs.capturedImage.value = captureMirroredVideoSnapshot(refs.videoRef.value, (blob) => {
      refs.capturedBlob.value = blob
    })
    if (animFrameId) {
      cancelAnimationFrame(animFrameId)
    }
  }

  const retakeSnapshot = () => {
    refs.capturedImage.value = null
    refs.capturedBlob.value = null
    startDetectionLoop()
  }

  const triggerFileSelect = () => {
    if (refs.fileInputRef.value) {
      refs.fileInputRef.value.click()
    }
  }

  const handleFileSelected = async (e) => {
    const file = e.target.files?.[0]
    if (!file) {
      return
    }
    if (file.size > 2 * 1024 * 1024) {
      refs.cameraErrorMsg.value = t('Profile.camera_modal.err_file_size')
      return
    }
    refs.cameraErrorMsg.value = ''
    refs.selectedFile.value = file
    if (refs.uploadedPreview.value) {
      URL.revokeObjectURL(refs.uploadedPreview.value)
    }
    refs.uploadedPreview.value = URL.createObjectURL(file)
    refs.uploadedFaceDetected.value = false
    refs.isCheckingFile.value = true
    await initMediaPipe()
    refs.uploadedFaceDetected.value = await verifyFaceInImageUrl(refs.uploadedPreview.value)
    refs.isCheckingFile.value = false
  }

  const switchCameraMode = (mode) => {
    refs.cameraActiveMode.value = mode
    refs.cameraErrorMsg.value = ''
    if (mode === 'camera') {
      startCamera()
    } else {
      stopCamera()
    }
  }

  const uploadCameraOrFileImage = async () => {
    refs.cameraErrorMsg.value = ''
    refs.cameraSubmitting.value = true
    try {
      const formData = new FormData()
      if (refs.cameraActiveMode.value === 'camera') {
        if (!refs.capturedBlob.value) {
          refs.cameraErrorMsg.value = t('Profile.camera_modal.err_capture_first')
          refs.cameraSubmitting.value = false
          return
        }
        formData.append('image', refs.capturedBlob.value, 'camera_avatar.jpg')
      } else {
        if (!refs.selectedFile.value) {
          refs.cameraErrorMsg.value = t('Profile.camera_modal.err_select_file_first')
          refs.cameraSubmitting.value = false
          return
        }
        formData.append('image', refs.selectedFile.value)
      }
      const { data } = await profileHttp.post(PROFILE_API.updateImage, formData)
      if (data?.success) {
        onPhotoSaved(data)
        closeCameraModal()
      } else {
        refs.cameraErrorMsg.value = data?.message || t('Profile.camera_modal.err_update_failed')
      }
    } catch (err) {
      refs.cameraErrorMsg.value = err?.response?.data?.message || t('Profile.camera_modal.err_server_connection')
    } finally {
      refs.cameraSubmitting.value = false
    }
  }

  return {
    stopCamera, openCameraModal, closeCameraModal, takeSnapshot, retakeSnapshot,
    triggerFileSelect, handleFileSelected, switchCameraMode, uploadCameraOrFileImage
  }
}

export { createProfileActionsController } from './profileActions'

export default PROFILE_API
