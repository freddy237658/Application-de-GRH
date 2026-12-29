import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { VitePWA } from 'vite-plugin-pwa'
import { defineConfig } from 'vitest/config'

// En Docker, l'API est joignable sur http://app:8000 ; en local hors Docker, sur http://localhost:8000.
const apiTarget = process.env.API_PROXY_TARGET ?? 'http://localhost:8000'

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    // Kiosque installable qui redémarre sans réseau (cahier §7) : l'application est mise en cache,
    // jamais les réponses de l'API (les pointages passent par la file Dexie).
    VitePWA({
      registerType: 'autoUpdate',
      includeAssets: ['favicon.svg', 'apple-touch-icon.png', 'kiosk.webmanifest'],
      // Application d'administration installable sur PC (Chrome, Edge) ; la tablette a son propre
      // manifeste (public/kiosk.webmanifest), choisi par src/pwa/install.ts sur les pages /kiosk.
      manifest: {
        id: '/admin',
        name: 'INNOVPOINTAGE',
        short_name: 'INNOVPOINTAGE',
        description: 'Gestion des présences : pointages, retards, anomalies, employés et kiosques.',
        lang: 'fr',
        start_url: '/admin',
        scope: '/',
        display: 'standalone',
        background_color: '#f8fafc',
        theme_color: '#0f3a6e',
        icons: [
          { src: '/pwa-192.png', sizes: '192x192', type: 'image/png' },
          { src: '/pwa-512.png', sizes: '512x512', type: 'image/png' },
          { src: '/pwa-maskable-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
        ],
        shortcuts: [
          { name: 'Présence en direct', url: '/admin/presence', icons: [{ src: '/pwa-192.png', sizes: '192x192' }] },
          { name: 'Pointages', url: '/admin/attendance', icons: [{ src: '/pwa-192.png', sizes: '192x192' }] },
          { name: 'Anomalies', url: '/admin/anomalies', icons: [{ src: '/pwa-192.png', sizes: '192x192' }] },
          { name: 'Employés', url: '/admin/employees', icons: [{ src: '/pwa-192.png', sizes: '192x192' }] },
        ],
      },
      workbox: {
        globPatterns: ['**/*.{js,css,html,svg,png,woff2,webmanifest}'],
        navigateFallback: '/index.html',
        navigateFallbackDenylist: [/^\/api\//, /^\/sanctum\//, /^\/up$/],
        maximumFileSizeToCacheInBytes: 4 * 1024 * 1024,
      },
    }),
  ],
  server: {
    port: 5173,
    // Le navigateur ne parle qu'à Vite (même origine) : les cookies de session Sanctum fonctionnent sans CORS.
    proxy: {
      '/api': { target: apiTarget, changeOrigin: false },
      '/sanctum': { target: apiTarget, changeOrigin: false },
      '/up': { target: apiTarget, changeOrigin: false },
    },
  },
  // `npm run preview` sert la version construite (avec le service worker) : même proxy que le développement.
  preview: {
    port: 4173,
    proxy: {
      '/api': { target: apiTarget, changeOrigin: false },
      '/sanctum': { target: apiTarget, changeOrigin: false },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
  },
})
