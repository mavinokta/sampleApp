<script setup>
/**
 * Backdrop.vue — Mobile/Tablet Sidebar Drawer Overlay
 *
 * Dual-Engine Parity -> `Modules\ThemeMng\Views\layout\tailwind.php`.
 */
import { useSidebar } from '@/composables/useSidebar'

const { toggleMobileSidebar, isMobileOpen } = useSidebar()
</script>

<template>
  <div
    v-if="isMobileOpen"
    class="fixed inset-0 z-20 bg-dark/60 backdrop-blur-sm lg:hidden"
    @click="toggleMobileSidebar"
  ></div>
</template>
