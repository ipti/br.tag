// Vite do TAG: JS e CSS novos, em frontend/. O legado (js/, themes/default/js) não passa por aqui.
//
// - root: frontend/. As entradas são descobertas por pasta, sem arquivo central de registro, para dois
//   agentes em módulos diferentes não editarem o mesmo arquivo:
//     pages/**/*.js   uma página (entra pelo TFrontend::registerEntry('pages/macete/x.js'))
//     entries/*.js    scripts globais do layout
//     styles/*.scss   folhas de estilo (TFrontend::registerStyle('styles/main.scss'))
// - saída: build/ (fora do git), com o manifest em build/.vite/manifest.json. Quem lê é o PHP
//   (app/src/Shared/Frontend/ViteManifest.php).
// - a ponte legada (script clássico) é outro build: vite.bridge.config.js.
import { mkdirSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

const repoRoot = dirname(fileURLToPath(import.meta.url));
const frontendRoot = resolve(repoRoot, 'frontend');
const hotFile = resolve(repoRoot, 'build', 'hot');

/**
 * Arquivo JavaScript que pode ser entrada de produção: tudo que termina em .js, MENOS os testes (`*.test.js` e
 * `*.spec.js`). Sem essa exclusão, um teste dentro de entries/ ou pages/ virava entrada do build (foi o caso de um
 * `entries/app.test.js`: 266 kB, com o Vitest dentro). Os testes ficam ao lado do código e o Vitest os acha sozinho.
 */
const ENTRY_JS = /^(?!.*\.(test|spec)\.js$).+\.js$/;

/** Arquivos de uma pasta de frontend/ que casam com `pattern`, como caminhos absolutos. */
function filesIn(folder, pattern, recursive) {
  const base = join(frontendRoot, folder);
  let names;
  try {
    names = readdirSync(base, { recursive, withFileTypes: true });
  } catch {
    return [];
  }

  return names
    .filter((entry) => entry.isFile() && pattern.test(entry.name))
    .map((entry) => join(entry.parentPath, entry.name));
}

// Em pages/, a pasta `shared/` (código que as páginas de um módulo importam) fica ao lado das páginas, mas não é página:
// virar entrada deixaria um bundle sem uso por arquivo. (Os testes já ficam de fora pelo ENTRY_JS.)
const SHARED_DIR = /(^|[\\/])shared[\\/]/;

function discoverEntries() {
  const found = [
    ...filesIn('pages', ENTRY_JS, true).filter((file) => !SHARED_DIR.test(relative(frontendRoot, file))),
    ...filesIn('entries', ENTRY_JS, false),
    ...filesIn('styles', /^[^_].*\.scss$/, false), // parciais (_nome.scss) não são entradas
  ];

  return found.sort().map((file) => relative(frontendRoot, file).split(sep).join('/'));
}

/**
 * Grava build/hot com a URL do servidor de desenvolvimento enquanto ele estiver no ar. O PHP (TFrontend) usa esse
 * arquivo para apontar os módulos para o servidor do Vite em vez de build/.
 */
function hotFilePlugin() {
  const devServerUrl = process.env.VITE_DEV_SERVER_URL || 'http://localhost:5173';
  const remove = () => rmSync(hotFile, { force: true });

  return {
    name: 'tag-hot-file',
    apply: 'serve',
    configureServer(server) {
      server.httpServer?.once('listening', () => {
        mkdirSync(dirname(hotFile), { recursive: true });
        writeFileSync(hotFile, devServerUrl);
      });
      server.httpServer?.once('close', remove);
      process.once('exit', remove);
      for (const signal of ['SIGINT', 'SIGTERM']) {
        process.once(signal, () => {
          remove();
          process.exit(0);
        });
      }
    },
  };
}

export default defineConfig(({ command }) => ({
  root: frontendRoot,
  // No servidor de desenvolvimento os módulos saem da raiz do servidor; no build, de /build/ (nginx).
  base: command === 'serve' ? '/' : '/build/',
  publicDir: false,
  plugins: [hotFilePlugin()],
  resolve: {
    alias: [
      // Os módulos importam 'jquery' e recebem a mesma instância que o legado usa (window.jQuery). Regex exata: um
      // alias de texto casa por prefixo e reescreveria também `jquery/algo`.
      { find: /^jquery$/, replacement: resolve(frontendRoot, 'vendor', 'jquery-global.js') },
    ],
  },
  css: {
    preprocessorOptions: {
      scss: {
        api: 'modern-compiler',
        // Sem silenceDeprecations: o design system (sass/scss) usa @use/@forward e a sintaxe atual (R3-CSS-02), então
        // qualquer aviso do Sass é novo e deve ser corrigido, não silenciado. Isso vale também para `mixed-decls`.
      },
    },
  },
  server: {
    host: true, // dentro do container o servidor precisa escutar em 0.0.0.0
    port: 5173,
    strictPort: true,
    watch: {
      // Bind mount no Windows não dispara eventos de arquivo: no compose, VITE_USE_POLLING=true liga o polling.
      usePolling: process.env.VITE_USE_POLLING === 'true',
    },
  },
  build: {
    outDir: resolve(repoRoot, 'build'),
    emptyOutDir: true,
    manifest: true,
    // Piso de navegadores do CSS (R2-FRONT-03). Sem isto o Vite usa a meta padrão (Chrome 111, Safari 16.4) e o
    // minificador reescreve `min-width`/`max-width` como `(width>=...)`, sintaxe que navegadores mais antigos
    // (por exemplo iPad/iOS antigo) ignoram, quebrando o layout responsivo do design system. Só afeta o CSS.
    cssTarget: ['chrome87', 'edge88', 'firefox78', 'safari13'],
    rollupOptions: {
      input: discoverEntries().map((entry) => resolve(frontendRoot, entry)),
    },
  },
}));
