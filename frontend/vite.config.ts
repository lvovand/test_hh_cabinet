/// <reference types="vitest/config" />
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// Сборка кладётся в Laravel: backend/public/app, Laravel отдаёт index.html на / и /o/{token}.
export default defineConfig({
  base: '/app/',
  plugins: [vue()],
  build: {
    outDir: '../backend/public/app',
    emptyOutDir: true,
  },
  server: {
    proxy: {
      '/api': 'http://127.0.0.1:8765',
    },
  },
  test: {
    environment: 'jsdom',
  },
})
