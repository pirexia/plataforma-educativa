import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import tailwindcss from '@tailwindcss/vite'

// SPA propia del backoffice, sin bundle común con `apps/web` (ADR-046 §4.1, ADR-096).
export default defineConfig({
  plugins: [vue(), tailwindcss()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: '127.0.0.1',
    // Distinto del 5173 de apps/web; es el origen de CORS_ALLOWED_ORIGINS (compose.yaml).
    port: 5174,
    strictPort: true,
    // Debe servirse desde el mismo host que la API para leer la cookie XSRF-TOKEN (issue #71).
    allowedHosts: ['.plataforma-bo.test'],
  },
})
