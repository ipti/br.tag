import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-CLASSDIARY-19: fluxo de navegacao do diario do professor (index -> classDays -> classDiary).
// Escrito contra o JS antigo (app/modules/classdiary/resources/index e classDays) e validado igual
// contra o JS novo (frontend/pages/classdiary/index.js e class-days.js).
test.describe('Diário de classe: navegação do professor', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  async function loginAs(page: Page, user: string): Promise<void> {
    await page.goto('/?r=site/login');
    await page.locator('#LoginForm_username').fill(user);
    await page.locator('#LoginForm_password').fill(process.env.TAG_TEST_PASSWORD ?? '');
    await page.locator('#LoginForm_year').selectOption(process.env.TAG_TEST_YEAR ?? '2026');
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
  }

  test('index -> classDays -> escolher Março/2026 -> 8 cartões de dia -> link para classDiary @smoke', async ({
    page,
    issues,
  }) => {
    await loginAs(page, 'teste_instructor');

    const indexResponse = await page.goto('/?r=classdiary/default/index');
    expect(indexResponse?.status(), 'status HTTP de classdiary/default/index').toBeLessThan(400);

    const classroomCard = page.locator('.js-add-classrooms-cards .t-cards', { hasText: '1º Ano A' }).first();
    await expect(classroomCard).toBeVisible({ timeout: 15_000 });

    await Promise.all([
      page.waitForURL(/[?&]r=classdiary\/default\/classDays/i, { timeout: 15_000 }),
      classroomCard.click(),
    ]);

    await expect(page.locator('h1')).toContainText('1º Ano A');

    const monthsSelect = page.locator('select.js-months');
    await expect(monthsSelect).toBeEnabled({ timeout: 15_000 });
    await expect(monthsSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    await Promise.all([
      page.waitForResponse((r) => r.url().includes('getDates'), { timeout: 15_000 }),
      monthsSelect.selectOption('2026-3', { force: true }),
    ]);

    await expect(page.locator('.js-subtitle')).toBeVisible();
    const dayCards = page.locator('.js-days-cards .t-cards');
    await expect(dayCards).toHaveCount(8, { timeout: 15_000 });

    const firstHrefRaw = await dayCards.first().evaluate((a) => (a as HTMLAnchorElement).href);
    const firstHref = new URL(firstHrefRaw);
    expect(firstHref.searchParams.get('r')?.toLowerCase()).toBe('classdiary/default/classdiary');
    expect(firstHref.searchParams.get('classroomFk')).toBe('9001');
    expect(firstHref.searchParams.get('stageFk')).toBe('14');
    expect(firstHref.searchParams.get('date')).toMatch(/^\d{2}\/03\/2026$/);

    expect(issues, 'erros de JS registrados no fluxo').toEqual([]);
  });
});
