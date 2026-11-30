// Build da ponte legada: um script CLÁSSICO (IIFE, sem import/export) que roda numa página que ainda carrega
// jQuery, bootstrap.js e os scripts de js/ como scripts normais. A ponte de verdade (a API global do common.js e
// do util.js) é do R3-FRONT-04; aqui só existe o esqueleto para o PHP já poder resolvê-la pelo manifest.
//
// Roda DEPOIS do build principal (npm run build) e por isso não esvazia a pasta de saída (build/ é do outro build).
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

const repoRoot = dirname(fileURLToPath(import.meta.url));
const frontendRoot = resolve(repoRoot, 'frontend');

export default defineConfig({
  root: frontendRoot,
  base: '/build/bridge/',
  publicDir: false,
  build: {
    outDir: resolve(repoRoot, 'build', 'bridge'),
    emptyOutDir: false,
    manifest: true, // build/bridge/.vite/manifest.json
    rollupOptions: {
      input: resolve(frontendRoot, 'legacy-bridge', 'index.js'),
      output: {
        format: 'iife',
        entryFileNames: 'assets/bridge-[hash].js',
      },
    },
  },
});
