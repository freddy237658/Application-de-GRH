import { defineConfig } from 'astro/config';

// SITE_URL : adresse publique du site (https://…), sert aux liens canoniques et au plan du site.
const site = process.env.SITE_URL || undefined;
const api = process.env.API_PROXY_TARGET ?? 'http://localhost:8000';

export default defineConfig({
  site,
  trailingSlash: 'always',
  build: { format: 'directory' },
  vite: {
    // Aucun script dans le HTML : la politique de sécurité (CSP) n'autorise que les fichiers du site.
    build: { assetsInlineLimit: 0 },
    server: {
      proxy: {
        // En production, c'est Nginx qui fait ce relais (infrastructure/docker/site/nginx.conf).
        '/api/demande': { target: api, changeOrigin: true, rewrite: () => '/api/v1/site/demo-requests' },
      },
    },
  },
});
