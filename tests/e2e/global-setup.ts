import { chromium, expect, type FullConfig } from '@playwright/test';
import { mkdirSync } from 'node:fs';
import { blockExternal } from './support/block-external';

/**
 * Autentica uma vez por perfil e grava os storageState usados pelos testes:
 *  - `.auth/state.json`: o usuário TAG_TEST_USER (padrão da suíte, em geral `teste_superuser`);
 *  - `.auth/admin.json`: o usuário TAG_TEST_ADMIN_USER (padrão `teste_admin`, com a MESMA senha), que enxerga os grupos
 *    de menu do fullmenu (o superuser só vê o item de sair). Os testes que precisam dele usam
 *    `test.use({ storageState: '.auth/admin.json' })`. O `yiic seedtestusers` cria os dois.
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
  const adminUser = process.env.TAG_TEST_ADMIN_USER ?? 'teste_admin';
  const year = process.env.TAG_TEST_YEAR ?? '2026';
  const baseURL = config.projects[0].use.baseURL ?? 'http://localhost';

  const browser = await chromium.launch();
  mkdirSync('.auth', { recursive: true });

  for (const { username, statePath } of [
    { username: user, statePath: '.auth/state.json' },
    { username: adminUser, statePath: '.auth/admin.json' },
  ]) {
    const context = await browser.newContext({
      baseURL,
      viewport: { width: 1280, height: 960 },
      locale: 'pt-BR',
      timezoneId: 'America/Sao_Paulo',
    });
    const page = await context.newPage();
    await blockExternal(page, new URL(baseURL).host);
    await page.goto('/?r=site/login');
    await page.locator('#LoginForm_username').fill(username);
    await page.locator('#LoginForm_password').fill(password);
    await page.locator('#LoginForm_year').selectOption(year);
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
    await expect(page.locator('#LoginForm_username'), `login de ${username}`).toHaveCount(0);
    await context.storageState({ path: statePath });
    await context.close();
  }

  await browser.close();
}
