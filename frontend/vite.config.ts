import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'
import { defineConfig } from 'vite'
import { VitePWA } from 'vite-plugin-pwa'

// https://vite.dev/config/
export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    VitePWA({
      registerType: 'autoUpdate',
      manifest: {
        name: 'CKB IDMS — Driver',
        short_name: 'CKB Driver',
        description: 'CKB Invoice Delivery Management — driver app',
        display: 'standalone',
        start_url: '/driver',
        scope: '/',
        theme_color: '#1c2853',
        background_color: '#ffffff',
        icons: [
          { src: '/brand/pwa-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/brand/pwa-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/brand/pwa-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
      },
      devOptions: { enabled: true },
    }),
  ],
  server: {
    host: true,
    port: 5173,
    proxy: {
      '/api': { target: 'http://127.0.0.1:8000', changeOrigin: true },
      '/sanctum': { target: 'http://127.0.0.1:8000', changeOrigin: true },
      '/storage': { target: 'http://127.0.0.1:8000', changeOrigin: true },
    },
  },
  preview: { port: 5173 },
})
