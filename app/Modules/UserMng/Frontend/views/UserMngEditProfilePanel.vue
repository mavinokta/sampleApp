<script setup>
/**
 * UserMngEditProfilePanel.vue — Extracted Profile Tab Panel for UserMngEdit.
 *
 * Keeps `UserMngEdit.vue` compact (`< 650` lines) while maintaining 100% Dual-Engine parity
 * with `app/Modules/UserMng/Views/usermng/edit/index.php` Tab 1 (including instant avatar
 * ObjectURL preview and selected filename indicator).
 */
import { computed } from 'vue'
import { useI18n } from '@/composables/useI18n'
import { resolveEditStatusHint, resolveUserMngGenderLabel } from '../utils/usermngApi'

const props = defineProps({
  profile: { type: Object, required: true },
  avatarDisplayUrl: { type: String, default: '' },
  avatarPreviewUrl: { type: String, default: '' },
  avatarFileName: { type: String, default: '' },
  userInitials: { type: String, default: 'U' },
  isSelf: { type: Boolean, default: false },
  isReadOnly: { type: Boolean, default: false },
  userActive: { type: Boolean, default: true },
  imageUploading: { type: Boolean, default: false },
  profileSaving: { type: Boolean, default: false },
  citiesLoading: { type: Boolean, default: false },
  yxlOptions: { type: Object, default: () => ({ gender: [] }) },
  phoneCodes: { type: Array, default: () => [] },
  allCountries: { type: Array, default: () => [] },
  cities: { type: Array, default: () => [] }
})

const emit = defineEmits(['update:userActive', 'country-change', 'image-change', 'submit'])

const { t, locale } = useI18n()

const resolvedAvatarSrc = computed(() => props.avatarPreviewUrl || props.avatarDisplayUrl || '')
const getGenderLabel = (opt) => resolveUserMngGenderLabel(opt, (locale && locale.value) || 'tr')

/**
 * Toggles the user's active account flag when permitted.
 *
 * @returns {void}
 */
const toggleAccountActive = () => {
  if (props.isSelf || props.isReadOnly) {
    return
  }
  emit('update:userActive', !props.userActive)
}
</script>

<template>
  <form @submit.prevent="emit('submit')" class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <div class="surface-box space-y-4 text-center">
        <h4 class="text-xs font-bold text-ld uppercase tracking-wider">{{ t('UserMng.profile_image.title') }}</h4>
        <div class="relative w-32 h-32 mx-auto rounded-md overflow-hidden border-2 border-ld bg-white dark:bg-dark flex items-center justify-center">
          <img v-if="resolvedAvatarSrc" :src="resolvedAvatarSrc" alt="Avatar" class="w-full h-full object-cover" />
          <div v-else class="w-full h-full flex items-center justify-center text-muted font-bold text-4xl">{{ userInitials }}</div>
        </div>
        <div v-if="!isReadOnly" class="space-y-2">
          <label class="btn w-full justify-center text-xs font-semibold cursor-pointer">
            <i :class="imageUploading ? 'pi pi-spin pi-spinner' : 'pi pi-upload'" class="text-xs me-1"></i>
            <span>{{ t('UserMng.upload_image') }}</span>
            <input type="file" name="image" class="hidden" accept="image/jpeg,image/png,image/webp" :disabled="imageUploading" @change="(e) => emit('image-change', e)" />
          </label>
          <p v-if="avatarFileName" class="text-xs font-semibold text-primary truncate">{{ t('UserMng.selected_file_prefix') }} {{ avatarFileName }}</p>
          <p class="text-xs text-muted">{{ t('UserMng.image_format_hint') }}</p>
        </div>
      </div>

      <div class="lg:col-span-2 space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.name') }} <span class="text-error">*</span></label>
            <input type="text" name="first_name" v-model="profile.first_name" minlength="2" maxlength="50" :disabled="isReadOnly" class="form-control" required />
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.lastName') }} <span class="text-error">*</span></label>
            <input type="text" name="last_name" v-model="profile.last_name" minlength="2" maxlength="50" :disabled="isReadOnly" class="form-control" required />
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.gender') }}</label>
            <select name="gender" v-model="profile.gender" :disabled="isReadOnly" class="form-select">
              <option value="">{{ t('UserMng.select') }}</option>
              <template v-if="yxlOptions?.gender && yxlOptions.gender.length">
                <option v-for="gOpt in yxlOptions.gender" :key="gOpt.code" :value="gOpt.code">{{ getGenderLabel(gOpt) }}</option>
              </template>
              <template v-else>
                <option value="male">{{ t('UserMng.gender_male') }}</option>
                <option value="female">{{ t('UserMng.gender_female') }}</option>
              </template>
            </select>
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.age') }}</label>
            <input type="number" name="age" v-model="profile.age" :disabled="isReadOnly" min="1" max="149" class="form-control" />
          </div>
          <div class="space-y-1 sm:col-span-2">
            <label class="form-label text-xs">{{ t('UserMng.phone_number') }}</label>
            <div class="flex gap-2">
              <select name="phone_country_code" v-model="profile.phone_country_code" :disabled="isReadOnly" class="form-select w-36 shrink-0">
                <option value="">{{ t('UserMng.code_short') }}</option>
                <option v-for="pc in phoneCodes" :key="pc.phonecode" :value="pc.phonecode">+{{ pc.phonecode }} {{ pc.name }}</option>
              </select>
              <input type="text" name="phone" v-model="profile.phone" minlength="7" maxlength="20" :disabled="isReadOnly" placeholder="5XX XXX XX XX" class="form-control grow" />
            </div>
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.nationality') }}</label>
            <select name="nationality" v-model="profile.nationality" :disabled="isReadOnly" class="form-select">
              <option value="">{{ t('UserMng.select') }}</option>
              <option v-for="c in allCountries" :key="c.id" :value="c.id">{{ c.text }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="form-label text-xs">{{ t('UserMng.country') }}</label>
            <select name="country" v-model="profile.country" :disabled="isReadOnly" @change="emit('country-change')" class="form-select">
              <option value="">{{ t('UserMng.select') }}</option>
              <option v-for="c in allCountries" :key="c.id" :value="c.id">{{ c.text }}</option>
            </select>
          </div>
          <div class="space-y-1 sm:col-span-2">
            <label class="form-label text-xs">{{ t('UserMng.city') }}</label>
            <select name="city" v-model="profile.city" :disabled="isReadOnly || citiesLoading" class="form-select">
              <option value="">{{ t('UserMng.select') }}</option>
              <option v-for="c in cities" :key="c.id" :value="c.id">{{ c.name || c.text }}</option>
            </select>
          </div>
          <div
            @click="toggleAccountActive"
            :class="(isSelf || isReadOnly) ? 'opacity-70 cursor-not-allowed' : 'cursor-pointer hover:border-primary/40 transition'"
            class="sm:col-span-2 flex items-center justify-between surface-box"
          >
            <div>
              <span class="text-xs font-bold text-ld block">{{ userActive ? t('UserMng.user_account_active') : t('UserMng.user_account_passive_label') }}</span>
              <span class="text-xs text-muted">{{ resolveEditStatusHint(isSelf, isReadOnly, userActive, t) }}</span>
            </div>
            <button
              type="button"
              role="switch"
              :aria-checked="String(userActive)"
              :aria-label="t('UserMng.user_account_active')"
              :disabled="isSelf || isReadOnly"
              :class="[userActive ? 'bg-primary' : 'bg-bodytext/40 dark:bg-darkgray', 'toggle-track', (isSelf || isReadOnly) ? 'cursor-not-allowed' : '']"
            >
              <span :class="[userActive ? 'ml-5' : 'ml-0', 'toggle-thumb']"></span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="!isReadOnly" class="form-actions">
      <button type="submit" :disabled="profileSaving" class="btn">
        <i :class="profileSaving ? 'pi pi-spin pi-spinner' : 'pi pi-check'" class="text-xs"></i>
        <span>{{ t('UserMng.update_profile_btn') }}</span>
      </button>
    </div>
  </form>
</template>
