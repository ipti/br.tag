// Parte pura do `npm run entries:check` (sem acesso a arquivo), para o Vitest testar.
// A leitura dos .php e do manifest, e o código de saída, ficam em scripts/entries-check.mjs.

/** Chamada com argumento. `TFrontend::registerEntry()` com parênteses vazios é só uma menção (em mensagem ou texto). */
const CALL = /TFrontend::(registerEntry|registerStyle)\((?!\s*\))/g;

/** Primeiro argumento, quando é um texto literal inteiro (`'pages/x.js'` ou `"pages/x.js"`) seguido de `,` ou `)`. */
const LITERAL_ARGUMENT = /^\s*(['"])([^'"\\$\n]+)\1\s*[,)]/;

/** O que vem antes da chamada, na mesma linha, indica comentário: `*` (docblock), `//`, `#` ou `/*`. */
const COMMENT_LINE = /^\s*(\*|\/\/|#|\/\*)/;

/** Mesma regra do TFrontend::assertKind: nome terminado em .css/.scss é folha de estilo. */
const STYLESHEET_NAME = /\.s?css$/;

/**
 * @typedef {{ method: 'registerEntry' | 'registerStyle', line: number, entry: string | null }} TFrontendCall
 * @typedef {{ type: 'missing' | 'wrong-kind', method: 'registerEntry' | 'registerStyle', entry: string, line: number }} EntryProblem
 */

/**
 * Procura as chamadas `TFrontend::registerEntry(...)` e `TFrontend::registerStyle(...)` no código PHP.
 * `entry` é null quando o primeiro argumento não é um texto literal (variável ou concatenação): essas não dá para
 * conferir sem executar o PHP.
 * @param {string} source conteúdo de um arquivo .php
 * @returns {TFrontendCall[]} as chamadas, na ordem em que aparecem
 */
export function findTFrontendCalls(source) {
    /** @type {TFrontendCall[]} */
    const calls = [];

    for (const match of source.matchAll(CALL)) {
        const start = match.index ?? 0;
        const lineStart = source.lastIndexOf('\n', start - 1) + 1;
        // Exemplos em docblock e código comentado não são chamadas (o próprio TFrontend.php traz exemplos).
        if (COMMENT_LINE.test(source.slice(lineStart, start))) {
            continue;
        }

        const literal = LITERAL_ARGUMENT.exec(source.slice(start + match[0].length));
        const line = source.slice(0, start).split('\n').length;

        calls.push({
            method: /** @type {'registerEntry' | 'registerStyle'} */ (match[1]),
            line,
            entry: literal ? literal[2] : null,
        });
    }

    return calls;
}

/**
 * Confere cada chamada com literal: a entrada precisa existir no manifest e ser do tipo certo (JavaScript em
 * `registerEntry`, `.scss`/`.css` em `registerStyle`).
 * @param {TFrontendCall[]} calls chamadas encontradas num arquivo
 * @param {Iterable<string>} manifestKeys chaves de build/.vite/manifest.json
 * @returns {EntryProblem[]} os problemas (vazio quando está tudo certo)
 */
export function checkCalls(calls, manifestKeys) {
    const known = new Set(manifestKeys);
    /** @type {EntryProblem[]} */
    const problems = [];

    for (const { method, entry, line } of calls) {
        if (entry === null) {
            continue;
        }

        const isStyle = STYLESHEET_NAME.test(entry);
        if (isStyle !== (method === 'registerStyle')) {
            problems.push({ type: 'wrong-kind', method, entry, line });
        } else if (!known.has(entry)) {
            problems.push({ type: 'missing', method, entry, line });
        }
    }

    return problems;
}

/** Arquivo de teste: `*.test.js`, `*.spec.js` (e as variantes .mjs, .cjs, .ts). */
const TEST_FILE = /\.(test|spec)\.[cm]?[jt]s$/;

/**
 * Entradas do manifest que são arquivos de teste. Um teste no build de produção é um erro (vira JavaScript servido às
 * páginas, com o framework de teste dentro): o `vite.config.js` exclui `*.test.js` da descoberta de entradas, e esta
 * conferência pega a recaída. Dependências de `node_modules` (chaves `../node_modules/...`) ficam de fora.
 * @param {Iterable<string>} manifestKeys chaves de build/.vite/manifest.json
 * @returns {string[]} as chaves que são testes
 */
export function findTestEntries(manifestKeys) {
    return [...manifestKeys].filter((key) => TEST_FILE.test(key) && !key.includes('node_modules'));
}
