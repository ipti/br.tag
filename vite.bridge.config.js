// Build da ponte legada (R3-FRONT-04): um script CLÁSSICO (IIFE, sem import/export) que ocupa nos layouts o lugar dos
// antigos themes/default/js/common.js e util.js (cópias congeladas em frontend/legacy-bridge/testing/legacy/). Roda numa página que carrega jQuery, jQuery UI, jquery.mask e bootstrap.js como
// scripts normais, e expõe os mesmos nomes globais dos dois arquivos mais o window.TAG (frontend/legacy-bridge/).
//
// O jQuery NÃO entra no pacote: o alias `jquery` aponta para frontend/vendor/jquery-global.js, que devolve
// `window.jQuery`, a instância que a página já carregou. Não repita o erro de 2024 (um bundle ES único com jQuery e
// plugins): aqui só o código do TAG é empacotado.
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
  resolve: {
    alias: [
      // Regex exata: um alias de texto casa por prefixo e reescreveria também `jquery/algo`.
      { find: /^jquery$/, replacement: resolve(frontendRoot, 'vendor', 'jquery-global.js') },
    ],
  },
  build: {
    outDir: resolve(repoRoot, 'build', 'bridge'),
    emptyOutDir: false,
    manifest: true, // build/bridge/.vite/manifest.json
    // Piso de navegadores do JS: o mesmo do CSS (vite.config.js, R2-FRONT-03). Não há dado de navegador (GA4) no
    // repositório para fixar um piso maior; este é conservador, para um script que roda em todas as páginas.
    target: ['chrome87', 'edge88', 'firefox78', 'safari13'],
    rollupOptions: {
      input: resolve(frontendRoot, 'legacy-bridge', 'index.js'),
      output: {
        format: 'iife',
        entryFileNames: 'assets/bridge-[hash].js',
      },
    },
  },
});
