import { defineConfig } from 'vitest/config'
import react from '@vitejs/plugin-react'
import tailwindcss from '@tailwindcss/vite'

const laravelProxy = {
  target: 'http://127.0.0.1:8000',
  changeOrigin: true,
  secure: false,
  configure: (proxy) => {
    proxy.on('error', (error, request) => {
      console.error('[Laravel proxy error]', request.url, error.message)
    })
  },
}

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: {
    proxy: {
      '/api': laravelProxy,
      '/sanctum': laravelProxy,
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: './src/test/setup.js',
    globals: true,
  },
})