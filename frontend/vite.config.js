import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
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
});
