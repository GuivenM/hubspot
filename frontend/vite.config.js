import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  server: {
    port: 5173,
    proxy: {
      '/api': {
        target: 'https://localhost',
        changeOrigin: true,
        secure: false,
        // /api/contacts → http://localhost/hubspot-api/api/contacts
        rewrite: (path) => path.replace(/^\/api/, '/hubspot-api/api'),
        configure: (proxy) => {
          proxy.on('error', (err) => console.log('Proxy error:', err))
          proxy.on('proxyReq', (proxyReq, req) => {
            // S'assurer que l'Authorization header est bien transmis
            if (req.headers['authorization']) {
              proxyReq.setHeader('Authorization', req.headers['authorization'])
            }
          })
        }
      }
    },
    allowedHosts: ['vagrantly-overplay-quack.ngrok-free.dev']
  },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    sourcemap: true,
  }
})
