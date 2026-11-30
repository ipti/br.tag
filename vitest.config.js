// Vitest do front: jsdom faz o papel do navegador e o setup carrega o jQuery 1.12.4 como a página carrega.
// Não reaproveita o vite.config.js (ele usa `root: frontend` e o plugin do build/hot, que não servem para teste);
// repete só o alias `jquery`.
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitest/config';

const jqueryGlobal = fileURLToPath(new URL('./frontend/vendor/jquery-global.js', import.meta.url));

export default defineConfig({
    resolve: {
        // Regex exata: um alias de texto casa por prefixo e quebraria `jquery/dist/jquery.js` (usado no setup).
        alias: [{ find: /^jquery$/, replacement: jqueryGlobal }],
    },
    test: {
        environment: 'jsdom',
        include: ['frontend/**/*.test.js'],
        setupFiles: ['frontend/test/setup.js'],
        coverage: {
            provider: 'v8',
            reporter: ['text', 'lcov'],
            reportsDirectory: 'coverage', // coverage/lcov.info é o que o Sonar lê
            include: ['frontend/**/*.js'],
            exclude: ['frontend/test/**', 'frontend/**/*.test.js'],
        },
    },
});
