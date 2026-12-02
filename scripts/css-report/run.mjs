/**
 * Relatório de seletores do design system sem uso aparente (R3-CSS-03). Só lê: não grava CSS, não remove nada.
 *
 * Uso (raiz do repositório):
 *   npm run css:report
 *
 * 1. Compila sass/scss/main.scss em memória (expanded, com source map).
 * 2. Roda o PurgeCSS (purgecss.config.cjs) sobre o CSS compilado, só para obter a lista de seletores rejeitados.
 * 3. Mapeia cada seletor de volta ao parcial (source map) e junta a evidência: a classe aparece como prefixo de
 *    concatenação? aparece em algum arquivo de texto do repositório fora do SCSS?
 * 4. Grava build/css-report/rejected.json (ordenado, sem data, para o resultado ser idêntico entre execuções) e
 *    build/css-report/rejected.md (a tabela por parcial do documento). build/ não é versionado.
 *
 * Classificação (sugestão, a decisão é de quem remove):
 *   uso dinâmico provável  alguma classe do seletor tem um prefixo montado por concatenação no código
 *   dúvida                 a classe aparece em arquivo de texto fora do SCSS e fora da lista de conteúdo
 *   sem uso confirmado     nem o nome nem prefixo de concatenação aparecem em lugar algum fora do SCSS
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

import fg from 'fast-glob';
import postcss from 'postcss';
import * as sass from 'sass-embedded';
import { SourceMapConsumer } from 'source-map-js';

const require = createRequire(import.meta.url);
const { PurgeCSS } = require('purgecss');
const config = require('./purgecss.config.cjs');

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
const outDir = path.join(root, 'build', 'css-report');
const entry = path.join(root, 'sass', 'scss', 'main.scss');

const CLASS_IN_SELECTOR = /\.(-?[_a-zA-Z][\w-]*)/g;
const MIN_PREFIX = 3;

/** @returns {{ css: string, sourceMap: object }} CSS compilado do design system, com source map */
function compileDesignSystem() {
  const result = sass.compile(entry, { style: 'expanded', sourceMap: true });
  return { css: result.css, sourceMap: result.sourceMap };
}

/**
 * @param {string} css CSS compilado
 * @returns {Promise<Set<string>>} seletores rejeitados pelo PurgeCSS
 */
async function rejectedSelectors(css) {
  const results = await new PurgeCSS().purge({
    content: config.content.map((glob) => (glob.startsWith('!') ? glob : path.join(root, glob).split(path.sep).join('/'))),
    css: [{ raw: css }],
    extractors: [{ extractor: config.extractor, extensions: ['php', 'js', 'ts', 'html'] }],
    safelist: config.safelist,
    ...config.options,
  });
  return new Set(results.flatMap((result) => result.rejected ?? []).map((selector) => selector.trim()));
}

/**
 * @param {string} css CSS compilado
 * @param {object} sourceMap source map do Sass
 * @param {Set<string>} rejected seletores rejeitados
 * @returns {{ found: { partial: string, line: number, selector: string }[], unmapped: string[] }} seletores com a origem e os que não a tiveram
 */
function mapToPartials(css, sourceMap, rejected) {
  const consumer = new SourceMapConsumer(sourceMap);
  const found = [];
  postcss.parse(css).walkRules((rule) => {
    for (const selector of rule.selectors) {
      const clean = selector.trim();
      if (!rejected.has(clean)) {
        continue;
      }
      const origin = consumer.originalPositionFor({ line: rule.source.start.line, column: rule.source.start.column - 1 });
      const partial = origin.source ? path.relative(path.join(root, 'sass', 'scss'), fileURLToPath(origin.source)).split(path.sep).join('/') : '(sem origem)';
      found.push({ partial, line: origin.line ?? 0, selector: clean });
    }
  });
  const unmapped = [...rejected].filter((selector) => !found.some((item) => item.selector === selector));
  return { found, unmapped };
}

/** @returns {Promise<{ tokens: Set<string>, prefixes: Set<string> }>} candidatos de uso (extrator) e prefixos de concatenação do código */
async function scanContent() {
  const files = await fg(config.content, { cwd: root, dot: false });
  const tokens = new Set();
  const prefixes = new Set();
  for (const file of files) {
    const text = readFileSync(path.join(root, file), 'utf8');
    for (const token of config.extractor(text)) {
      tokens.add(token);
    }
    // Só o token inteiro conta: 't-badge-' sozinho é prefixo de concatenação; o 't-badge-' dentro de 't-badge-info' não.
    for (const token of text.match(/[A-Za-z0-9_-]+/g) ?? []) {
      if (token.length > MIN_PREFIX && /[A-Za-z]/.test(token) && /[-_]$/.test(token)) {
        prefixes.add(token);
      }
    }
  }
  return { tokens, prefixes };
}

/**
 * @param {string} name nome da classe (sem o ponto)
 * @returns {boolean} true se a safelist cobre o nome
 */
function isSafelisted(name) {
  return config.safelist.standard.some((item) => (item instanceof RegExp ? item.test(name) : item === name));
}

// Onde procurar o nome de uma classe que o extrator não achou: qualquer arquivo de texto do repositório fora do SCSS,
// da documentação e das cópias de trabalho. Equivale ao `git grep -F` do método, sem depender do PATH.
const WIDE_FILES = '**/*.{php,phtml,js,mjs,cjs,ts,css,html,htm,twig,json,xml,yml,yaml,txt,sql}';
const WIDE_IGNORE = [
  '**/node_modules/**',
  '**/vendor/**',
  '**/runtime/**',
  '.git/**',
  '.claude/**',
  '.codegraph/**',
  'build/**',
  'coverage/**',
  'assets/**',
  'app/export/**',
  'app/import/**',
  'sass/scss/**',
  'docs/**',
  'package-lock.json',
  'scripts/css-report/**',
  'tests/e2e/specs/__snapshots__/**',
];

/**
 * @param {Set<string>} names nomes de classe (sem o ponto)
 * @returns {Promise<Set<string>>} os nomes que aparecem em algum arquivo de texto fora do SCSS e da documentação
 */
async function namesOutsideScss(names) {
  const found = new Set();
  if (names.size === 0) {
    return found;
  }
  const files = await fg(WIDE_FILES, { cwd: root, dot: false, ignore: WIDE_IGNORE });
  for (const file of files) {
    const text = readFileSync(path.join(root, file), 'utf8');
    for (const name of names) {
      if (!found.has(name) && text.includes(name)) {
        found.add(name);
      }
    }
  }
  return found;
}

/**
 * O PurgeCSS rejeita o seletor inteiro quando UMA das classes falta; só as que faltam entram na evidência.
 *
 * @param {string} selector seletor rejeitado
 * @param {Set<string>} tokens candidatos de uso achados pelo extrator
 * @returns {string[]} classes do seletor que não aparecem no código e não estão na safelist
 */
function missingClasses(selector, tokens) {
  const all = [...selector.matchAll(CLASS_IN_SELECTOR)].map((match) => match[1]);
  return all.filter((name) => !tokens.has(name) && !isSafelisted(name));
}

/**
 * @param {string} name nome da classe (sem o ponto)
 * @param {Set<string>} prefixes prefixos de concatenação do código
 * @returns {string | undefined} o maior prefixo de concatenação que a classe começa
 */
function concatenationPrefix(name, prefixes) {
  return [...prefixes].filter((candidate) => name.startsWith(candidate)).sort((a, b) => b.length - a.length)[0];
}

/**
 * @param {string} selector seletor rejeitado
 * @param {{ tokens: Set<string>, prefixes: Set<string>, outside: Set<string> }} content tokens, prefixos de concatenação e nomes achados fora do SCSS
 * @returns {{ classification: string, evidence: string }} classificação sugerida e a evidência
 */
function classify(selector, content) {
  const { tokens, prefixes, outside } = content;
  const classes = missingClasses(selector, tokens);
  if (classes.length === 0) {
    return { classification: 'dúvida', evidence: 'rejeitado por tag, id, atributo ou pseudo-elemento, sem classe ausente' };
  }
  const dynamic = [];
  const elsewhere = [];
  for (const name of classes) {
    const prefix = concatenationPrefix(name, prefixes);
    if (prefix) {
      dynamic.push(`${name} ~ ${prefix}`);
    } else if (outside.has(name)) {
      elsewhere.push(name);
    }
  }
  if (dynamic.length > 0) {
    return { classification: 'uso dinâmico provável', evidence: `classe(s) ausente(s) com prefixo montado por concatenação: ${dynamic.join('; ')}` };
  }
  if (elsewhere.length > 0) {
    return { classification: 'dúvida', evidence: `classe(s) ausente(s) que aparecem fora da lista de conteúdo: ${elsewhere.join(', ')}` };
  }
  return { classification: 'sem uso confirmado', evidence: `classe(s) ausente(s): ${classes.join(', ')}; nome e prefixos sem resultado fora do SCSS` };
}

/**
 * @param {{ partial: string, line: number, selector: string, classification: string, evidence: string }[]} rows linhas do relatório
 * @returns {string} tabela por parcial em Markdown
 */
function toMarkdown(rows) {
  const lines = [];
  const partials = [...new Set(rows.map((row) => row.partial))];
  for (const partial of partials) {
    lines.push(`### \`${partial}\``, '', '| Linha | Seletor | Classificação | Evidência |', '| ---: | --- | --- | --- |');
    for (const row of rows.filter((item) => item.partial === partial)) {
      const selector = row.selector.replaceAll('|', String.raw`\|`); // o "|" quebraria a coluna da tabela
      lines.push(`| ${row.line} | \`${selector}\` | ${row.classification} | ${row.evidence} |`);
    }
    lines.push('');
  }
  return `${lines.join('\n')}\n`;
}

/** @returns {Promise<{ summary: object, unmapped: string[], rejected: object[] }>} o relatório completo, sem gravar nada */
async function buildReport() {
  const { css, sourceMap } = compileDesignSystem();
  const rejected = await rejectedSelectors(css);
  const { found, unmapped } = mapToPartials(css, sourceMap, rejected);
  const { tokens, prefixes } = await scanContent();

  const unique = [...new Map(found.map((item) => [`${item.partial}:${item.line}:${item.selector}`, item])).values()];
  const toSearch = new Set(unique.flatMap((item) => missingClasses(item.selector, tokens)).filter((name) => !concatenationPrefix(name, prefixes)));
  const content = { tokens, prefixes, outside: await namesOutsideScss(toSearch) };
  const rows = unique
    .map((item) => ({ ...item, ...classify(item.selector, content) }))
    .toSorted((a, b) => a.partial.localeCompare(b.partial) || a.line - b.line || a.selector.localeCompare(b.selector));

  const summary = {};
  for (const row of rows) {
    summary[row.classification] = (summary[row.classification] ?? 0) + 1;
  }
  return { summary, unmapped: unmapped.toSorted((a, b) => a.localeCompare(b)), rejected: rows };
}

async function main() {
  const report = await buildReport();
  const { summary, unmapped, rejected: rows } = report;
  mkdirSync(outDir, { recursive: true });
  writeFileSync(path.join(outDir, 'rejected.json'), `${JSON.stringify(report, null, 2)}\n`);
  writeFileSync(path.join(outDir, 'rejected.md'), toMarkdown(rows));

  console.log(`css:report: ${rows.length} seletor(es) rejeitado(s) em ${new Set(rows.map((row) => row.partial)).size} parcial(is); ${unmapped.length} sem origem.`);
  for (const [name, count] of Object.entries(summary).toSorted(([a], [b]) => a.localeCompare(b))) {
    console.log(`  ${name}: ${count}`);
  }
  console.log(`  relatório: ${path.relative(root, path.join(outDir, 'rejected.json'))} e rejected.md (nenhum CSS foi alterado)`);
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  await main();
}

export { buildReport, rejectedSelectors };
