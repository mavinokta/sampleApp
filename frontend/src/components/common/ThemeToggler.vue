<script setup>
/**
 * ThemeToggler.vue (TailwindAdmin Blue_Theme Dark/Light Toggle Button)
 */
import { useTheme } from '@/composables/useTheme'
import { useI18n } from '@/composables/useI18n'

const { toggleTheme } = useTheme()
const { t } = useI18n()
</script>

<template>
  <button
    type="button"
    class="p-2 rounded-md text-muted hover:text-primary hover:bg-lightprimary dark:hover:bg-darkprimary transition focus:outline-hidden cursor-pointer"
    :title="t('App.header.toggle_theme')"
    :aria-label="t('App.header.toggle_theme')"
    @click.prevent="toggleTheme"
  >
    <i class="pi pi-sun text-base hidden dark:inline-block"></i>
    <i class="pi pi-moon text-base dark:hidden"></i>
  </button>
</template>
