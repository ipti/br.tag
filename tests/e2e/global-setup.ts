import { chromium, expect, type FullConfig } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { blockExternal } from './support/block-external';

/**
 * Autentica uma vez e grava o storageState usado por todos os testes.
 * O ano letivo é fixo (TAG_TEST_YEAR) para os snapshots não mudarem com a data.
 */
export default async function globalSetup(config: FullConfig): Promise<void> {
  const user = process.env.TAG_TEST_USER;
  const password = process.env.TAG_TEST_PASSWORD;
  if (!user || !password) {
    throw new Error(
      'Defina TAG_TEST_USER e TAG_TEST_PASSWORD (usuário de teste do ambiente de desenvolvimento). ' +
        'A senha nunca fica no repositório. Veja tests/e2e/README.md.',
    );
  }
  const year = process.env.TAG_TEST_YEAR ?? '2026';
  const baseURL = config.projects[0].use.baseURL ?? 'http://localhost';

  const browser = await chromium.launch();
  const context = await browser.newContext({
    baseURL,
    viewport: { width: 1280, height: 960 },
    locale: 'pt-BR',
    timezoneId: 'America/Sao_Paulo',
  });
  const page = await context.newPage();
  await blockExternal(page, new URL(baseURL).host);
  await page.goto('/?r=site/login');
  await page.locator('#LoginForm_username').fill(user);
  await page.locator('#LoginForm_password').fill(password);
  await page.locator('#LoginForm_year').selectOption(year);
  await page.getByRole('button', { name: 'Entrar' }).click();
  await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
  await expect(page.locator('#LoginForm_username')).toHaveCount(0);

  mkdirSync('.auth', { recursive: true });
  await context.storageState({ path: '.auth/state.json' });
  await browser.close();
}
