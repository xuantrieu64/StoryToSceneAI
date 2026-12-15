import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath } from 'node:url'
import { defineConfig } from 'vite'

/**
 * Hai cách chạy dev:
 * 1. Docker (docker-compose.yml): truy cập qua nginx http://localhost – nginx tự chuyển /api, /blog… về Laravel.
 *    Container đặt STORYTOSCENE_DOCKER=1 để HMR đi qua cổng của nginx.
 * 2. `npm run dev` trên máy (http://localhost:5173): Vite proxy các đường dẫn backend về
 *    DEV_BACKEND_URL (mặc định nginx của stack Docker ở http://localhost).
 */
const inDocker = process.env.STORYTOSCENE_DOCKER === '1'
const backend = process.env.DEV_BACKEND_URL || 'http://localhost'
const backendPaths = ['/api', '/storage', '/sitemap.xml', '/robots.txt']

// https://vite.dev/config/
export default defineConfig({
  plugins: [tailwindcss(), react()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    host: true,
    port: 5173,
    watch: { usePolling: true }, // cần cho Windows/macOS
    // HMR qua nginx chỉ khi chạy trong Docker; chạy trực tiếp thì dùng cổng mặc định của Vite.
    hmr: inDocker ? { clientPort: Number(process.env.HMR_CLIENT_PORT || 80) } : undefined,
    proxy: inDocker ? undefined : Object.fromEntries(backendPaths.map((path) => [path, { target: backend, changeOrigin: true }])),
    // Laravel (container "app") lấy index.html qua http://frontend:5173 để render trang Blog có SEO.
    allowedHosts: ['frontend'],
  },
  build: {
    cssCodeSplit: true,
    rollupOptions: {
      output: {
        manualChunks(id) {
          if (!id.includes('node_modules')) return undefined
          if (id.includes('react-dom') || id.includes('react-router') || /[/\\]node_modules[/\\]react[/\\]/.test(id)) {
            return 'react-vendor'
          }
          if (id.includes('@tanstack') || id.includes('axios')) {
            return 'query-vendor'
          }
          if (id.includes('react-hook-form') || id.includes('@hookform') || id.includes('zod')) {
            return 'form-vendor'
          }
          if (id.includes('lucide-react')) {
            return 'icons-vendor'
          }
          return undefined
        },
      },
    },
  },
})
