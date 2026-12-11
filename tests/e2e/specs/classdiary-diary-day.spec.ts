import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-CLASSDIARY-20: fluxos da pagina classDiary (frequencia real + conteudo/plano/nova aula/habilidades com stub).
// Escrito contra o JS antigo (app/modules/classdiary/resources/classDiary/functions.js) e validado igual
// contra o JS novo (frontend/pages/classdiary/class-diary.js), comparando o corpo de POST capturado.
test.describe.configure({ mode: 'serial' });

const DIARY_URL =
  '/?r=classdiary/default/classDiary&classroomFk=9001&stageFk=14&disciplineFk=&disciplineName=&classroomName=1%C2%BA%20Ano%20A&date=03/03/2026';

test.describe('Diário de classe: dia do professor (classDiary)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  async function loginAs(page: Page, user: string): Promise<void> {
    await page.goto('/?r=site/login');
    await page.locator('#LoginForm_username').fill(user);
    await page.locator('#LoginForm_password').fill(process.env.TAG_TEST_PASSWORD ?? '');
    await page.locator('#LoginForm_year').selectOption(process.env.TAG_TEST_YEAR ?? '2026');
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
  }

  test('frequência real: marcar falta, confirmar após reload e desmarcar no fim @smoke', async ({ page, issues }) => {
    await loginAs(page, 'teste_instructor');

    const response = await page.goto(DIARY_URL);
    expect(response?.status(), 'status HTTP de classDiary').toBeLessThan(400);

    const checkbox = page.locator('.js-frequency-element .js-table-frequency .js-frequency-checkbox:not([disabled])').first();
    await expect(checkbox).toBeVisible({ timeout: 15_000 });

    const studentId = (await checkbox.getAttribute('data-studentId')) ?? '';
    const schedule = (await checkbox.getAttribute('data-schedule')) ?? '';
    expect(studentId).not.toBe('');
    expect(schedule).not.toBe('');

    // Garante estado inicial desmarcado
    if (await checkbox.isChecked()) {
      await Promise.all([
        page.waitForResponse((r) => /saveFresquency/i.test(r.url()) && r.status() < 400),
        checkbox.uncheck(),
      ]);
    }

    // Marca falta e captura o corpo do POST
    const [markRequest] = await Promise.all([
      page.waitForRequest((r) => /saveFresquency/i.test(r.url()) && r.method() === 'POST'),
      page.waitForResponse((r) => /saveFresquency/i.test(r.url()) && r.status() < 400),
      checkbox.check(),
    ]);

    const markBody = new URLSearchParams(markRequest.postData() ?? '');
    expect(markBody.get('classroom_id')).toBe('9001');
    expect(markBody.get('date')).toBe('03/03/2026');
    expect(markBody.get('schedule')).toBe(schedule);
    expect(markBody.get('studentId')).toBe(studentId);
    expect(markBody.get('fault')).toBe('1');
    expect(markBody.get('stageFk')).toBe('14');

    // Recarrega a pagina e confirma que a falta persistiu em class_faults
    await page.reload();
    const reloadedCheckbox = page.locator(
      `.js-frequency-element .js-table-frequency .js-frequency-checkbox[data-studentId="${studentId}"][data-schedule="${schedule}"]`,
    );
    await expect(reloadedCheckbox).toBeVisible({ timeout: 15_000 });
    await expect(reloadedCheckbox).toBeChecked();

    // Desfaz a falta gravada no fim (class_faults nao tem chave unica)
    const [unmarkRequest] = await Promise.all([
      page.waitForRequest((r) => /saveFresquency/i.test(r.url()) && r.method() === 'POST'),
      page.waitForResponse((r) => /saveFresquency/i.test(r.url()) && r.status() < 400),
      reloadedCheckbox.uncheck(),
    ]);
    const unmarkBody = new URLSearchParams(unmarkRequest.postData() ?? '');
    expect(unmarkBody.get('fault')).toBe('0');

    expect(issues, 'erros de JS registrados na frequência').toEqual([]);
  });

  test('conteúdo, nova aula, validação, habilidades e corpo de POST (stub) @smoke', async ({ page, issues }) => {
    await loginAs(page, 'teste_instructor');

    await page.route(/[?&]r=classdiary\/default\/GetClassesContents/i, (route) =>
      route.fulfill({
        status: 200,
        contentType: 'application/json; charset=UTF-8',
        body: JSON.stringify({
          valid: true,
          courseClasses: [
            { id: 101, cpname: 'Plano Alfa', order: 1, content: 'Leitura guiada', edid: 3, edname: 'Português' },
            { id: 102, cpname: 'Plano Beta', order: 2, content: 'Escrita criativa', edid: 3, edname: 'Português' },
          ],
          classContents: ['101'],
        }),
      }),
    );

    const capturedPosts: string[] = [];
    await page.route(/[?&]r=classdiary\/default\/SaveClassContents/i, (route) => {
      capturedPosts.push(route.request().postData() ?? '');
      return route.fulfill({ status: 200, contentType: 'application/json', body: '{}' });
    });

    const response = await page.goto(DIARY_URL);
    expect(response?.status(), 'status HTTP de classDiary').toBeLessThan(400);

    await expect(page.locator('.js-hide-is-not-valid').first()).toBeVisible({ timeout: 15_000 });
    await expect(page.locator('select[name="coursePlan[]"] option')).toHaveCount(2);

    // 1) Salvar sem nova aula (hasNewClassContent=false)
    await Promise.all([
      page.waitForResponse((r) => /SaveClassContents/i.test(r.url())),
      page.locator('.js-save-course-plan').click(),
    ]);

    expect(capturedPosts).toHaveLength(1);
    const firstPost = new URLSearchParams(capturedPosts[0]);
    expect(firstPost.get('stageFk')).toBe('14');
    expect(firstPost.get('date')).toBe('03/03/2026');
    expect(firstPost.get('classroomFk')).toBe('9001');
    expect(firstPost.get('hasNewClassContent')).toBe('false');
    expect(firstPost.getAll('classContent[]')).toEqual(['101']);

    // 2) Abrir painel "Nova Aula" e validar os 4 campos obrigatórios
    await page.locator('.js-new-class-content').click();
    await expect(page.locator('.js-new-class-content')).toHaveText('Cancelar');
    await expect(page.locator('.js-add-new-class-content-form')).toBeVisible();

    await page.locator('.js-save-course-plan').click();
    const validateBox = page.locator('.js-validate');
    await expect(validateBox).toBeVisible();
    await expect(validateBox).toContainText('O campo de conteúdo é obrigatório');
    await expect(validateBox).toContainText('O campo de metodologia é obrigatório');
    await expect(validateBox).toContainText('O campo de plano de aula é obrigatório');
    await expect(validateBox).toContainText('Selecione pelo menos uma habilidade');
    expect(capturedPosts).toHaveLength(1);

    // 3) Preencher nova aula, adicionar/remover/readicionar habilidade e salvar (hasNewClassContent=true)
    await page.evaluate(() => {
      const planSelect = document.querySelector('select.js-course-plan-id') as HTMLSelectElement | null;
      if (planSelect && !planSelect.querySelector('option[value="55"]')) {
        planSelect.appendChild(new Option('Plano Novo E2E', '55'));
      }
      const abilitySelect = document.querySelector('select.js-add-abilities') as HTMLSelectElement | null;
      if (abilitySelect && !abilitySelect.querySelector('option[value="77"]')) {
        abilitySelect.appendChild(new Option('EF01LP01 - Habilidade E2E', '77'));
      }
    });

    await page.locator('select.js-course-plan-id').selectOption('55', { force: true });
    await page.locator('.js-class-content-textarea').fill('Conteúdo E2E');
    await page.locator('.js-class-content-methodology').fill('Metodologia E2E');

    // Adicionar e remover habilidade
    await page.locator('select.js-add-abilities').selectOption('77', { force: true });
    await expect(page.locator('.courseplan-abilities-selected .ability-panel-option')).toHaveCount(1);
    await page.locator('.courseplan-abilities-selected .js-remove-abilitie').click();
    await expect(page.locator('.courseplan-abilities-selected .ability-panel-option')).toHaveCount(0);

    // Readicionar habilidade e salvar
    await page.locator('select.js-add-abilities').selectOption('77', { force: true });
    await expect(page.locator('.courseplan-abilities-selected .ability-panel-option')).toHaveCount(1);

    await Promise.all([
      page.waitForResponse((r) => /SaveClassContents/i.test(r.url())),
      page.locator('.js-save-course-plan').click(),
    ]);

    expect(capturedPosts).toHaveLength(2);
    const secondPost = new URLSearchParams(capturedPosts[1]);
    expect(secondPost.get('hasNewClassContent')).toBe('true');
    expect(secondPost.get('content')).toBe('Conteúdo E2E');
    expect(secondPost.get('methodology')).toBe('Metodologia E2E');
    expect(secondPost.get('coursePlanId')).toBe('55');
    expect(secondPost.getAll('abilities[]')).toEqual(['77']);

    await expect(page.locator('.js-new-class-content')).toHaveText('Nova Aula');
    await expect(page.locator('.js-add-new-class-content-form')).toBeHidden();
    expect(issues, 'erros de JS registrados no fluxo de conteúdo').toEqual([]);
  });
});
