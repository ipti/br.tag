import { defineConfig } from '@playwright/test';
import { resolve } from 'node:path';
import base from '../playwright.config';

/**
 * Configuração do relatório JQMIGRATE (card R2-FRONT-04). É separada da suíte principal de propósito: o
 * `npx playwright test` do CI não a roda; ela existe para gerar o relatório sob demanda.
 *
 * Rode a partir de tests/e2e, com as mesmas variáveis da suíte (TAG_BASE_URL, TAG_TEST_USER, TAG_TEST_PASSWORD):
 *   npx playwright test -c jqmigrate/playwright.config.ts
 * e depois, na raiz do repositório:
 *   node tests/e2e/jqmigrate/report.mjs
 *
 * Os avisos só aparecem com o jQuery Migrate NÃO minificado, ou seja, com a aplicação em modo desenvolvimento
 * (variável de ambiente YII_DEBUG ligada). Em produção o Migrate .min é mudo.
 */
export default defineConfig({
  ...base,
  testDir: '.',
  testMatch: /.*\.spec\.ts$/,
  globalSetup: resolve(__dirname, '../global-setup.ts'),
  reporter: [['list']],
  use: { ...base.use, storageState: resolve(__dirname, '../.auth/state.json') },
  projects: [{ name: 'jqmigrate' }],
});
