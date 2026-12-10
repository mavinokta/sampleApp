/**
 * Shared Navigation Sidebar State Composable (`frontend/src/composables/useSidebar.js`)
 *
 * Manages desktop expand/collapse, mobile/tablet drawer visibility below the `lg` (`1024px`)
 * Tailwind breakpoint, and Escape-to-close keyboard behavior.
 */
import { ref, computed, onMounted, onUnmounted, provide, inject } from 'vue'

const SidebarSymbol = Symbol()

/**
 * Provides reactive sidebar state and controls to descendant layout components.
 *
 * @returns {Record<string, any>} Reactive sidebar state and actions
 */
export function useSidebarProvider() {
  const isExpanded = ref(true)
  const isMobileOpen = ref(false)
  const isMobile = ref(false)
  const isHovered = ref(false)
  const activeItem = ref(null)
  const openSubmenu = ref(null)

  /**
   * Updates responsive drawer state when the viewport crosses the `lg` (`1024px`) breakpoint.
   *
   * @returns {void}
   */
  const handleResize = () => {
    const mobile = window.innerWidth < 1024
    isMobile.value = mobile
    if (!mobile) {
      isMobileOpen.value = false
    }
  }

  /**
   * Closes the mobile/tablet sidebar drawer when Escape is pressed.
   *
   * @param {KeyboardEvent} event DOM keyboard event
   * @returns {void}
   */
  const handleEscapeKey = (event) => {
    if (event.key === 'Escape' && isMobileOpen.value) {
      isMobileOpen.value = false
    }
  }

  onMounted(() => {
    handleResize()
    window.addEventListener('resize', handleResize)
    document.addEventListener('keydown', handleEscapeKey)
  })

  onUnmounted(() => {
    window.removeEventListener('resize', handleResize)
    document.removeEventListener('keydown', handleEscapeKey)
  })

  /**
   * Toggles the mobile drawer on small viewports or desktop expanded state otherwise.
   *
   * @returns {void}
   */
  const toggleSidebar = () => {
    if (isMobile.value) {
      isMobileOpen.value = !isMobileOpen.value
    } else {
      isExpanded.value = !isExpanded.value
    }
  }

  /**
   * Toggles the mobile/tablet sidebar drawer visibility.
   *
   * @returns {void}
   */
  const toggleMobileSidebar = () => {
    isMobileOpen.value = !isMobileOpen.value
  }

  /**
   * Sets hover preview state for collapsed desktop sidebar.
   *
   * @param {boolean} value Hover state flag
   * @returns {void}
   */
  const setIsHovered = (value) => {
    isHovered.value = value
  }

  /**
   * Tracks the currently selected sidebar menu item key.
   *
   * @param {string|null} item Menu item identifier
   * @returns {void}
   */
  const setActiveItem = (item) => {
    activeItem.value = item
  }

  /**
   * Toggles a collapsible submenu group key.
   *
   * @param {string} item Submenu identifier
   * @returns {void}
   */
  const toggleSubmenu = (item) => {
    openSubmenu.value = openSubmenu.value === item ? null : item
  }

  const context = {
    isExpanded: computed(() => (isMobile.value ? false : isExpanded.value)),
    isMobileOpen,
    isHovered,
    activeItem,
    openSubmenu,
    toggleSidebar,
    toggleMobileSidebar,
    setIsHovered,
    setActiveItem,
    toggleSubmenu,
  }

  provide(SidebarSymbol, context)

  return context
}

/**
 * Injects the shared sidebar context provided by `<SidebarProvider>`.
 *
 * @returns {Record<string, any>} Reactive sidebar state and controls
 */
export function useSidebar() {
  const context = inject(SidebarSymbol)
  if (!context) {
    throw new Error(
      'useSidebar must be used within a component that has SidebarProvider as an ancestor',
    )
  }
  return context
}
