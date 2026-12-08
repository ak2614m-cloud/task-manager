import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    // In development, send /api calls to Laravel (php artisan serve)
    proxy: {
      '/api': 'http://127.0.0.1:8000',
    },
  },
});
