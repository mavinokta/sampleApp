/**
 * Vue 3 MPA Core Shell Entry Point (`frontend/src/main.js`)
 *
 * Configures global Axios/fetch CSRF synchronization, PrimeVue Aura theme tokens,
 * core UI components, and mounts the server-hydrated root application onto `#app`.
 */
import { createApp, defineAsyncComponent } from 'vue'
import PrimeVue from 'primevue/config'
import Aura from '@primevue/themes/aura'
import { definePreset } from '@primevue/themes'
import ToggleSwitch from 'primevue/toggleswitch'
import Message from 'primevue/message'
import InputText from 'primevue/inputtext'
import Button from 'primevue/button'
import Card from 'primevue/card'
import Tag from 'primevue/tag'
import './style.css'
import App from './App.vue'
import { setupGlobalCsrf } from './utils/globalCsrf'

setupGlobalCsrf()

/**
 * Aligns PrimeVue Aura semantic primary tokens dynamically with the active TailwindAdmin `data-color-theme` CSS variables.
 */
const TailwindAdminPreset = definePreset(Aura, {
  semantic: {
    primary: {
      50: 'color-mix(in srgb, var(--primary) 8%, white)',
      100: 'color-mix(in srgb, var(--primary) 16%, white)',
      200: 'color-mix(in srgb, var(--primary) 30%, white)',
      300: 'color-mix(in srgb, var(--primary) 50%, white)',
      400: 'color-mix(in srgb, var(--primary) 75%, white)',
      500: 'var(--primary)',
      600: 'var(--primary-emphasis)',
      700: 'color-mix(in srgb, var(--primary) 78%, black)',
      800: 'color-mix(in srgb, var(--primary) 64%, black)',
      900: 'color-mix(in srgb, var(--primary) 50%, black)',
      950: 'color-mix(in srgb, var(--primary) 34%, black)'
    }
  }
})

const app = createApp(App)
app.use(PrimeVue, {
  theme: {
    preset: TailwindAdminPreset,
    options: {
      darkModeSelector: '.dark'
    }
  }
})

// Lightweight PrimeVue primitives
app.component('ToggleSwitch', ToggleSwitch)
app.component('Message', Message)
app.component('InputText', InputText)
app.component('Button', Button)
app.component('Card', Card)
app.component('Tag', Tag)

// Code-split heavier PrimeVue components so initial bundle stays small & fast
app.component('Select', defineAsyncComponent(() => import('primevue/select')))
app.component('MultiSelect', defineAsyncComponent(() => import('primevue/multiselect')))
app.component('AutoComplete', defineAsyncComponent(() => import('primevue/autocomplete')))
app.component('Dialog', defineAsyncComponent(() => import('primevue/dialog')))
app.component('DataTable', defineAsyncComponent(() => import('primevue/datatable')))
app.component('Column', defineAsyncComponent(() => import('primevue/column')))
app.component('Tabs', defineAsyncComponent(() => import('primevue/tabs')))
app.component('TabList', defineAsyncComponent(() => import('primevue/tablist')))
app.component('Tab', defineAsyncComponent(() => import('primevue/tab')))
app.component('TabPanels', defineAsyncComponent(() => import('primevue/tabpanels')))
app.component('TabPanel', defineAsyncComponent(() => import('primevue/tabpanel')))

app.mount('#app')
