import { defineConfig } from '@playwright/test';

/**
 * Suite E2E do TAG (card R1-FRONT-01).
 *
 * Variáveis de ambiente:
 *   TAG_BASE_URL       URL da aplicação (padrão http://localhost)
 *   TAG_TEST_USER      usuário de teste (obrigatória, ver global-setup.ts)
 *   TAG_TEST_PASSWORD  senha do usuário de teste (obrigatória; nunca fica no repositório)
 *   TAG_TEST_YEAR      ano letivo fixo (padrão 2026)
 *
 * Os snapshots são gerados e comparados na imagem oficial mcr.microsoft.com/playwright (Linux),
 * para não variarem por máquina. Veja o README desta pasta.
 */
export default defineConfig({
  testDir: './specs',
  // sem {platform} e sem {projectName}: um único conjunto de base, sempre gerado no Linux da imagem oficial
  snapshotPathTemplate: '{testDir}/__snapshots__/{arg}{ext}',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  forbidOnly: !!process.env.CI,
  reporter: [['list'], ['html', { open: 'never' }]],
  globalSetup: './global-setup.ts',
  timeout: 60_000,
  expect: {
    toHaveScreenshot: {
      animations: 'disabled',
      caret: 'hide',
      scale: 'css',
      maxDiffPixelRatio: 0.002,
    },
  },
  use: {
    baseURL: process.env.TAG_BASE_URL ?? 'http://localhost',
    viewport: { width: 1280, height: 960 },
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
    storageState: '.auth/state.json',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [
    { name: 'smoke', grep: /@smoke/ },
    { name: 'visual', grep: /@visual/ },
  ],
});
