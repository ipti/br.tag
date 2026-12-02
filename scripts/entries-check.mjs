#!/usr/bin/env node
// `npm run entries:check`: confere se toda entrada que as views pedem ao Vite existe no build.
//
// Procura nos .php de app/ e themes/ as chamadas literais TFrontend::registerEntry('...') e registerStyle('...') e
// compara com build/.vite/manifest.json. Sem isso, um erro de digitação (ou um arquivo que ninguém criou) só aparece em
// produção, quando o TFrontend lança a exceção. Rode depois de `npm run build`.
//
// Também reprova se o manifest tiver um arquivo de teste (`*.test.js`) como entrada: o `vite.config.js` os exclui, e esta
// conferência pega a recaída.
//
// Saída: 0 tudo certo; 1 há entradas faltando, do tipo errado ou um teste no manifest; 2 não achou o manifest.
// Chamadas cujo argumento não é um texto literal não podem ser conferidas: são listadas como aviso.
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { checkCalls, findTFrontendCalls, findTestEntries } from './lib/entries-check.mjs';

const repoRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const manifestPath = join(repoRoot, 'build', '.vite', 'manifest.json');
const SCAN_ROOTS = ['app', 'themes'];
const SKIPPED_DIRECTORIES = new Set(['vendor', 'node_modules', 'runtime', 'assets', '.git']);

/** @returns {string[]} caminhos dos .php, sem descer em vendor, node_modules, runtime e assets */
function phpFiles(directory) {
    const found = [];
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const path = join(directory, entry.name);
        if (entry.isDirectory()) {
            if (!SKIPPED_DIRECTORIES.has(entry.name)) {
                found.push(...phpFiles(path));
            }
        } else if (entry.isFile() && entry.name.endsWith('.php')) {
            found.push(path);
        }
    }

    return found;
}

if (!existsSync(manifestPath)) {
    console.error(`entries:check: manifest não encontrado em ${relative(repoRoot, manifestPath)}. Rode "npm run build" antes.`);
    process.exit(2);
}

let manifestKeys;
try {
    manifestKeys = Object.keys(JSON.parse(readFileSync(manifestPath, 'utf8')));
} catch (error) {
    console.error(`entries:check: o manifest não é um JSON válido (${error.message}). Rode "npm run build" de novo.`);
    process.exit(2);
}
const testEntries = findTestEntries(manifestKeys);
if (testEntries.length > 0) {
    for (const key of testEntries) {
        console.error(`entries:check: o manifest tem um arquivo de teste como entrada: ${key} (teste em entries/ ou pages/ vira JavaScript de produção; mova-o para fora dessas pastas).`);
    }
    process.exit(1);
}
const problems = [];
const dynamic = [];
let checked = 0;

for (const root of SCAN_ROOTS) {
    const directory = join(repoRoot, root);
    if (!existsSync(directory)) {
        continue;
    }

    for (const file of phpFiles(directory)) {
        const shown = relative(repoRoot, file).split(sep).join('/');
        const calls = findTFrontendCalls(readFileSync(file, 'utf8'));

        for (const call of calls) {
            if (call.entry === null) {
                dynamic.push(`${shown}:${call.line}`);
            } else {
                checked += 1;
            }
        }
        for (const problem of checkCalls(calls, manifestKeys)) {
            problems.push({ ...problem, file: shown });
        }
    }
}

for (const place of dynamic) {
    console.warn(`entries:check: aviso: ${place} usa um nome que não é literal; não dá para conferir.`);
}

if (problems.length > 0) {
    for (const { file, line, method, entry, type } of problems) {
        const why =
            type === 'missing'
                ? 'não existe no manifest (crie o arquivo em frontend/ e rode "npm run build")'
                : method === 'registerEntry'
                  ? 'é uma folha de estilo: use TFrontend::registerStyle()'
                  : 'não é uma folha de estilo (.scss): use TFrontend::registerEntry()';
        console.error(`${file}:${line}: ${method}('${entry}') ${why}`);
    }
    console.error(`entries:check: ${problems.length} problema(s) em ${checked} chamada(s) conferida(s).`);
    process.exit(1);
}

console.log(`entries:check: ${checked} chamada(s) conferida(s), todas existem no manifest.`);
