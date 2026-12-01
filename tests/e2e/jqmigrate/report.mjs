#!/usr/bin/env node
/**
 * Gera docs/arquitetura/jqmigrate-relatorio.md a partir de tests/e2e/jqmigrate/out/jqmigrate.json (card R2-FRONT-04).
 *
 * Uso, na raiz do repositório, depois de rodar o teste (veja jqmigrate/playwright.config.ts):
 *   node tests/e2e/jqmigrate/report.mjs
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const input = resolve(here, 'out/jqmigrate.json');
const output = resolve(here, '../../../docs/arquitetura/jqmigrate-relatorio.md');

const { pages } = JSON.parse(readFileSync(input, 'utf8'));

/** Escapa o pipe para a mensagem caber numa célula de tabela Markdown. */
const cell = (text) => String(text).replace(/\|/g, '\\|').replace(/\n/g, ' ');

const byMessage = new Map();
for (const page of pages) {
  for (const warning of page.warnings) {
    const entry = byMessage.get(warning.message) ?? { pages: new Set(), origins: new Set() };
    entry.pages.add(page.id);
    entry.origins.add(warning.origin);
    byMessage.set(warning.message, entry);
  }
}

const lines = [];
lines.push('# Relatório do jQuery Migrate');
lines.push('');
lines.push('> Gerado por `tests/e2e/jqmigrate` (card R2-FRONT-04). Não edite à mão: rode o teste e `node tests/e2e/jqmigrate/report.mjs`.');
lines.push('');
lines.push(
  'Cada página abaixo foi aberta num navegador com a aplicação em modo desenvolvimento (jQuery Migrate 1.4.1 **sem** minificar, que é o que escreve os avisos `JQMIGRATE`). ' +
    'O Migrate avisa uma vez por tipo de uso depreciado em cada carga de página; a coluna "Origem" é o primeiro arquivo da pilha que não é do jQuery nem do Migrate.',
);
lines.push('');
lines.push(
  'O que o relatório **não** cobre: só a carga da página. Cliques, envios de formulário, diálogos e chamadas AJAX que disparam outros usos depreciados não são percorridos (o Migrate só avisa quando o código roda). ' +
    'Páginas sem jQuery (traço nas colunas de versão) não carregam nenhum script: o layout do portal dos pais (desde o R1-FRONT-07) e o `reportsclean`; `resultsmanagement` responde HTTP 500 com a base semeada (R1-QA-01) e a ilha usa o jQuery sem Migrate.',
);
lines.push('');
lines.push('## Resumo por página');
lines.push('');
lines.push('| Página | Rota | jQuery | Migrate | Arquivos do jQuery baixados | Avisos |');
lines.push('|---|---|---|---|---|---|');
for (const page of pages) {
  const note = page.knownIssue ? ` (defeito conhecido: ${cell(page.knownIssue)})` : '';
  lines.push(
    `| ${page.id}${note} | \`${page.route}\` | ${page.jquery ?? '—'} | ${page.migrate ?? '—'} | ${page.coreScripts.length} | ${page.warnings.length} |`,
  );
}
lines.push('');
lines.push('## Avisos por página');
lines.push('');
const withWarnings = pages.filter((page) => page.warnings.length > 0);
if (withWarnings.length === 0) {
  lines.push('Nenhum aviso `JQMIGRATE` em nenhuma página.');
  lines.push('');
}
for (const page of withWarnings) {
  lines.push(`### ${page.id} — \`${page.route}\``);
  lines.push('');
  lines.push('| Aviso | Origem |');
  lines.push('|---|---|');
  for (const warning of page.warnings) lines.push(`| ${cell(warning.message)} | \`${cell(warning.origin)}\` |`);
  lines.push('');
}
lines.push('## Avisos agrupados (o que consertar antes do R8)');
lines.push('');
if (byMessage.size === 0) {
  lines.push('Nada a consertar.');
} else {
  lines.push('| Aviso | Páginas | Origens |');
  lines.push('|---|---|---|');
  const rows = [...byMessage.entries()].sort((a, b) => b[1].pages.size - a[1].pages.size);
  for (const [message, entry] of rows) {
    lines.push(`| ${cell(message)} | ${entry.pages.size} | ${[...entry.origins].map((o) => `\`${cell(o)}\``).join('<br>')} |`);
  }
}
lines.push('');

writeFileSync(output, lines.join('\n'));
console.log(`Relatório escrito em ${output} (${pages.length} páginas, ${byMessage.size} avisos distintos).`);
