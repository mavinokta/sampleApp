<script setup>
/**
 * SidebarProvider.vue — Root Context Provider for Navigation Sidebar State
 */
import { useSidebarProvider } from '@/composables/useSidebar'

useSidebarProvider()
</script>

<template>
  <slot></slot>
</template>
