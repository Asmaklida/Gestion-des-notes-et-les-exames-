import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';

/**
 * Content-Security-Policy des builds de production : le navigateur n'exécute que
 * les scripts d'ExamNote et n'envoie de requêtes qu'à l'API configurée. Un script
 * injecté ne pourrait donc pas expédier le jeton de connexion ailleurs.
 * (Pas en développement : le serveur Vite a besoin de scripts en ligne.)
 * frame-ancestors ne fonctionne pas dans une balise <meta> : à ajouter en en-tête
 * sur l'hébergement (README §10).
 */
function contentSecurityPolicy(mode) {
  return {
    name: 'examnote-csp',
    apply: 'build',
    transformIndexHtml() {
      const env = loadEnv(mode, process.cwd(), 'VITE_');
      const api = new URL(env.VITE_API_URL || 'http://localhost:8000/api').origin;
      const politique = [
        "default-src 'self'",
        "script-src 'self'",
        // Recharts et les composants positionnent des éléments par attribut style.
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
        "font-src 'self' https://fonts.gstatic.com",
        // Photos de profil servies par l'API.
        `img-src 'self' data: blob: ${api}`,
        `connect-src 'self' ${api}`,
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
      ].join('; ');
      return [{ tag: 'meta', attrs: { 'http-equiv': 'Content-Security-Policy', content: politique }, injectTo: 'head-prepend' }];
    },
  };
}

export default defineConfig(({ mode }) => ({
  plugins: [react(), contentSecurityPolicy(mode)],
  server: {
    port: 5173,
  },
  build: {
    rollupOptions: {
      output: {
        // Découpe les dépendances lourdes : Recharts et ses utilitaires D3 ne
        // sont plus regroupés dans un seul chunk supérieur à 500 Ko.
        manualChunks(id) {
          if (!id.includes('node_modules')) return undefined;
          if (/[\\/]node_modules[\\/]recharts[\\/]/.test(id)) return 'recharts';
          if (/[\\/]node_modules[\\/](d3-[^\\/]+|victory-vendor|internmap|robust-predicates)[\\/]/.test(id)) return 'd3';
          if (/[\\/]node_modules[\\/](react-dom|react|scheduler)[\\/]/.test(id)) return 'react';
          if (/[\\/]node_modules[\\/]react-router/.test(id)) return 'router';
          return undefined;
        },
      },
    },
  },
  test: {
    environment: 'jsdom',
    globals: true,
    setupFiles: './src/tests/setup.js',
    // Les tests Playwright (e2e/) ne sont pas des tests Vitest.
    include: ['src/**/*.test.{js,jsx}'],
    css: true,
  },
}));
