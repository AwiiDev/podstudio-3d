/// <reference types="vitest" />
import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The loader is the only entry. Everything else (React, Konva, Three.js, fonts) is code-split and
// fetched when the customer opens the studio. `base: './'` makes chunk URLs relative to the loader,
// so the build works wherever WordPress serves the plugin from.
export default defineConfig({
  plugins: [react()],
  base: './',
  build: {
    outDir: '../assets/build',
    emptyOutDir: true,
    manifest: true,
    target: 'es2020',
    sourcemap: false,
    chunkSizeWarningLimit: 1500,
    rollupOptions: {
      input: 'src/loader.ts',
    },
  },
  test: {
    environment: 'node',
    include: ['src/**/*.test.ts'],
  },
});
