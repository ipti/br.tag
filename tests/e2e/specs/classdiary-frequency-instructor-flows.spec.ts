import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-CLASSDIARY-22: fluxos da tela de frequencia do professor (`classdiary/classes/frequency` como `teste_instructor`).
// Escrito contra o JS antigo (`_initialization_instructor.js`) e validado igual contra o JS novo (`frequency-instructor.js`),
// comparando os corpos de POST capturados.
//
// As leituras (`getMonthsAndDisciplines` e `getFrequency` da turma 9001) batem no servidor real.
// Os POSTs de gravacao (`saveFrequency` e `saveJustification`) sao interceptados para capturar o corpo exato
// sem gravar linhas na tabela `log` (preservando o snapshot `home @visual`).
test.describe('Diário de classe: frequência (professor)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  async function loginAs(page: Page, user: string): Promise<void> {
    await page.goto('/?r=site/login');
    await page.locator('#LoginForm_username').fill(user);
    await page.locator('#LoginForm_password').fill(process.env.TAG_TEST_PASSWORD ?? '');
    await page.locator('#LoginForm_year').selectOption(process.env.TAG_TEST_YEAR ?? '2026');
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
  }

  test('turma 9001 -> Março/2026 -> acordeão do dia, falta, justificativa e desmarcação @smoke', async ({
    page,
    issues,
  }) => {
    await loginAs(page, 'teste_instructor');

    const saveFrequencyPosts: string[] = [];
    const saveJustificationPosts: string[] = [];

    await page.route(/[?&]r=classdiary\/classes\/saveFrequency(&|$)/i, (route) => {
      saveFrequencyPosts.push(route.request().postData() ?? '');
      return route.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
    });

    await page.route(/[?&]r=classdiary\/classes\/saveJustification(&|$)/i, (route) => {
      saveJustificationPosts.push(route.request().postData() ?? '');
      return route.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
    });

    const response = await page.goto('/?r=classdiary/classes/frequency');
    expect(response?.status(), 'status HTTP de classdiary/classes/frequency').toBeLessThan(400);

    // 1) Seleciona turma 9001 -> carrega meses do servidor real
    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      page.locator('select#classroom').selectOption('9001', { force: true }),
    ]);

    const monthSelect = page.locator('select#month');
    await expect(monthSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    // 2) Seleciona Março/2026 -> carrega acordeão por dia (8 dias)
    await Promise.all([
      page.waitForResponse((r) => /getFrequency/i.test(r.url()) && r.status() < 400),
      monthSelect.selectOption('2026-3', { force: true }),
    ]);

    const accordion = page.locator('#frequency-container #accordion');
    await expect(accordion).toBeVisible({ timeout: 15_000 });
    await expect(accordion.locator('.ui-accordion-header')).toHaveCount(8);

    // 3) Marca falta no primeiro aluno do primeiro dia do acordeão
    const firstCheckbox = accordion.locator('.ui-accordion-content').first().locator('.frequency-checkbox:not([disabled])').first();
    await expect(firstCheckbox).toBeVisible();
    const studentId = (await firstCheckbox.getAttribute('studentid')) ?? '';
    const day = (await firstCheckbox.getAttribute('day')) ?? '';
    const schedule = (await firstCheckbox.getAttribute('schedule')) ?? '';
    expect(studentId).not.toBe('');

    await Promise.all([
      page.waitForResponse((r) => /saveFrequency/i.test(r.url())),
      firstCheckbox.check(),
    ]);

    expect(saveFrequencyPosts).toHaveLength(1);
    const markBody = new URLSearchParams(saveFrequencyPosts[0]);
    expect(markBody.get('classroomId')).toBe('9001');
    expect(markBody.get('studentId')).toBe(studentId);
    expect(markBody.get('day')).toBe(day);
    expect(markBody.get('month')).toBe('3');
    expect(markBody.get('year')).toBe('2026');
    expect(markBody.get('schedule')).toBe(schedule);
    expect(markBody.get('fault')).toBe('1');

    // 4) Ícone de justificativa fica visível -> abre modal, digita texto com <b>x</b> e aspas, salva
    const cellWrapper = firstCheckbox.locator('../..');
    const justificationIcon = cellWrapper.locator('.frequency-justification-icon');
    await expect(justificationIcon).toBeVisible();
    await justificationIcon.click();

    const modal = page.locator('#save-justification-modal');
    await expect(modal).toBeVisible();
    const justificationText = 'Atestado <b>médico</b> "ok"';
    await modal.locator('.justification-text').fill(justificationText);

    await Promise.all([
      page.waitForResponse((r) => /saveJustification/i.test(r.url())),
      modal.locator('.btn-save-justification').click(),
    ]);

    expect(saveJustificationPosts).toHaveLength(1);
    const justBody = new URLSearchParams(saveJustificationPosts[0]);
    expect(justBody.get('classroomId')).toBe('9001');
    expect(justBody.get('studentId')).toBe(studentId);
    expect(justBody.get('day')).toBe(day);
    expect(justBody.get('month')).toBe('3');
    expect(justBody.get('year')).toBe('2026');
    expect(justBody.get('schedule')).toBe(schedule);
    expect(justBody.get('justification')).toBe(justificationText);
    await expect(firstCheckbox).toHaveAttribute('title', justificationText);

    // 5) Desmarca falta -> fault=0 e ícone volta a ficar oculto
    await Promise.all([
      page.waitForResponse((r) => /saveFrequency/i.test(r.url())),
      firstCheckbox.uncheck(),
    ]);
    expect(saveFrequencyPosts).toHaveLength(2);
    expect(new URLSearchParams(saveFrequencyPosts[1]).get('fault')).toBe('0');
    await expect(justificationIcon).toHaveClass(/hide/);

    expect(issues, 'erros de JS registrados no fluxo de frequência do professor').toEqual([]);
  });

  test('campos obrigatórios (.alert-required-fields) e erro valid:false (stub) @smoke', async ({ page, issues }) => {
    await loginAs(page, 'teste_instructor');

    await page.route(/[?&]r=classdiary\/classes\/getFrequency(&|$)/i, (route) =>
      route.fulfill({
        status: 200,
        contentType: 'text/html; charset=UTF-8',
        body: JSON.stringify({
          valid: false,
          error: 'Mês/Ano sem aula no Quadro de Horário.',
        }),
      }),
    );

    const response = await page.goto('/?r=classdiary/classes/frequency');
    expect(response?.status()).toBeLessThan(400);

    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      page.locator('select#classroom').selectOption('9001', { force: true }),
    ]);

    // Seleciona mês vazio -> mostra .alert-required-fields
    await page.locator('select#month').selectOption('', { force: true });
    await expect(page.locator('.alert-required-fields')).toBeVisible();

    // Seleciona Março/2026 -> stub devolve valid:false
    await Promise.all([
      page.waitForResponse((r) => /getFrequency/i.test(r.url())),
      page.locator('select#month').selectOption('2026-3', { force: true }),
    ]);

    await expect(page.locator('.alert-incomplete-data')).toBeVisible();
    await expect(page.locator('.alert-incomplete-data')).toContainText('sem aula no Quadro de Horário');
    expect(issues, 'erros de JS registrados em campos obrigatórios/valid:false').toEqual([]);
  });
});
