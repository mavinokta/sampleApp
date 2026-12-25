import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

// https://vite.dev/config/
export default defineConfig({
  base: './',
  // CodeIgniter 4 serves static webroot assets directly from `../public`; disable Vite publicDir copying
  publicDir: false,
  plugins: [
    vue(),
    tailwindcss()
  ],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
      'vue': fileURLToPath(new URL('./node_modules/vue', import.meta.url)),
      'axios': fileURLToPath(new URL('./node_modules/axios', import.meta.url)),
      'primevue': fileURLToPath(new URL('./node_modules/primevue', import.meta.url)),
      'alpinejs': fileURLToPath(new URL('./node_modules/alpinejs', import.meta.url)),
      'html5-qrcode': fileURLToPath(new URL('./node_modules/html5-qrcode', import.meta.url)),
      '@mediapipe/tasks-vision': fileURLToPath(new URL('./node_modules/@mediapipe/tasks-vision', import.meta.url))
    }
  },
  server: {
    fs: {
      allow: ['..']
    },
    proxy: {
      '/api': {
        target: 'http://ci4shield.test',
        changeOrigin: true,
        secure: false
      }
    }
  },
  build: {
    outDir: '../public/dist',
    emptyOutDir: true,
    manifest: true,
    rollupOptions: {
      input: {
        index: fileURLToPath(new URL('./index.html', import.meta.url)),
        alpine: fileURLToPath(new URL('./src/alpine-entry.js', import.meta.url))
      },
      output: {
        entryFileNames: (chunkInfo) => (chunkInfo.name === 'alpine' ? 'assets/alpine-[hash].js' : 'assets/app-[hash].js'),
        chunkFileNames: 'assets/v-[hash].js',
        assetFileNames: 'assets/s-[hash].[ext]'
      }
    }
  }
})
