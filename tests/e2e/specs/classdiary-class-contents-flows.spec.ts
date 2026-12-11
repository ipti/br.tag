import type { Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R4-CLASSDIARY-23: fluxos das telas de aulas ministradas (classContents e validateClassContents).
// Escrito contra o JS antigo (app/modules/classdiary/resources/legacy/classes/class-contents/*)
// e validado igual contra o JS novo (frontend/pages/classdiary/{class-contents,validate-class-contents}.js),
// comparando os corpos de POST capturados.
//
// As leituras (`getMonthsAndDisciplines` e `getClassContents` da turma 9001) batem no servidor real.
// O POST de gravacao (`saveClassContents`) e interceptado para capturar o corpo exato
// sem gravar linhas na tabela `log` (preservando o snapshot `home @visual`).
test.describe('Diário de classe: aulas ministradas (edição)', () => {
  test('turma 9001 -> Março/2026 -> diário geral e por aluno, salvar e imprimir @smoke', async ({
    page,
    issues,
  }) => {
    const savePosts: string[] = [];

    await page.route(/[?&]r=classdiary\/classes\/saveClassContents(&|$)/i, (route) => {
      savePosts.push(route.request().postData() ?? '');
      return route.fulfill({ status: 200, contentType: 'text/plain', body: '' });
    });

    const response = await page.goto('/?r=classdiary/classes/classContents');
    expect(response?.status(), 'status HTTP de classdiary/classes/classContents').toBeLessThan(400);

    // 1) Seleciona turma 9001 (etapa menor) -> carrega meses do servidor real
    const classroomSelect = page.locator('select#classroom');
    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      classroomSelect.selectOption('9001', { force: true }),
    ]);

    const monthSelect = page.locator('select#month');
    await expect(monthSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    // 2) Seleciona Março/2026 -> carrega dias letivos reais
    await Promise.all([
      page.waitForResponse((r) => /getClassContents/i.test(r.url()) && r.status() < 400),
      monthSelect.selectOption('2026-3', { force: true }),
    ]);

    const table = page.locator('#class-contents');
    await expect(table).toBeVisible({ timeout: 15_000 });
    const rows = table.locator('tbody tr.day-row');
    await expect(rows).toHaveCount(8);
    await expect(page.locator('#given-classes')).toContainText('Total de carga horária do mês:');
    await expect(page.locator('#print-button')).toBeVisible();
    await expect(page.locator('#save')).toBeVisible();

    // 3) Abre modal "Diário de Aula" do primeiro dia, preenche diário geral e de aluno com HTML/aspas
    const firstRow = rows.first();
    const firstDay = (await firstRow.getAttribute('day')) ?? '';
    expect(firstDay).not.toBe('');

    await firstRow.locator('.classroom-diary-button').click();
    const modal = page.locator('#js-classroomdiary');
    await expect(modal).toBeVisible();

    const generalDiaryText = 'Diário geral <b>teste</b> "aspas"';
    const studentDiaryText = 'Observação <i>aluno</i> "ok"';

    await modal.locator('.classroom-diary-textarea').fill(generalDiaryText);

    const firstStudentHeader = modal.locator('#accordion .ui-accordion-header').first();
    await firstStudentHeader.click();
    const firstStudentTextarea = modal.locator('.js-student-classroom-diary').first();
    await expect(firstStudentTextarea).toBeVisible();
    const firstStudentId = (await firstStudentTextarea.getAttribute('studentid')) ?? '';
    expect(firstStudentId).not.toBe('');
    await firstStudentTextarea.fill(studentDiaryText);

    await modal.locator('.js-add-classroom-diary').click();
    await expect(modal).toBeHidden();

    // 4) Reabre o modal no mesmo dia e confirma persistência nos inputs ocultos da linha
    await firstRow.locator('.classroom-diary-button').click();
    await expect(modal).toBeVisible();
    await expect(modal.locator('.classroom-diary-textarea')).toHaveValue(generalDiaryText);
    await expect(modal.locator(`.js-student-classroom-diary[studentid="${firstStudentId}"]`)).toHaveValue(
      studentDiaryText,
    );
    await modal.locator('button[data-dismiss="modal"]').first().click();
    await expect(modal).toBeHidden();

    // 5) Salva e valida o corpo exato do POST saveClassContents
    await Promise.all([
      page.waitForResponse((r) => /saveClassContents/i.test(r.url())),
      page.locator('#save').click(),
    ]);

    expect(savePosts).toHaveLength(1);
    const body = new URLSearchParams(savePosts[0]);
    expect(body.get('classroom')).toBe('9001');
    expect(body.get('month')).toBe('3');
    expect(body.get('year')).toBe('2026');
    expect(body.get('classContents[0][day]')).toBe(firstDay);
    expect(body.get('classContents[0][diary]')).toBe(generalDiaryText);
    expect(body.get('classContents[0][students][0][id]')).toBe(firstStudentId);
    expect(body.get('classContents[0][students][0][diary]')).toBe(studentDiaryText);
    await expect(page.locator('.alert-save')).toBeVisible();

    // 6) Botão imprimir abre relatório com parâmetros corretos
    await page.evaluate(() => {
      const w = window as unknown as { __openedUrls?: string[] };
      w.__openedUrls = [];
      window.open = ((u?: string | URL) => {
        w.__openedUrls?.push(String(u ?? ''));
        return null;
      }) as typeof window.open;
    });
    await page.locator('#print-button').click();
    const openedUrls = await page.evaluate(
      () => (window as unknown as { __openedUrls?: string[] }).__openedUrls ?? [],
    );
    expect(openedUrls).toHaveLength(1);
    expect(openedUrls[0]).toMatch(/schoolreport\/reports\/ClassContentsReport/i);
    expect(openedUrls[0]).toContain('classroomId=9001');
    expect(openedUrls[0]).toContain('month=3');
    expect(openedUrls[0]).toContain('year=2026');

    expect(issues, 'erros de JS registrados no fluxo de edição').toEqual([]);
  });

  test('planos de curso agrupados no select2 e tratamento de valid:false @smoke', async ({ page, issues }) => {
    let callCount = 0;

    await page.route(/[?&]r=classdiary\/classes\/getClassContents(&|$)/i, (route) => {
      callCount += 1;
      if (callCount === 1) {
        return route.fulfill({
          status: 200,
          contentType: 'text/html; charset=UTF-8',
          body: JSON.stringify({
            valid: true,
            totalClasses: 4,
            totalClassContents: 1,
            courseClasses: [
              {
                id: '101',
                cpid: '10',
                cpname: 'Plano A',
                order: 1,
                content: 'Frações básicas',
                edid: '5',
                edname: 'Matemática',
              },
              {
                id: '102',
                cpid: '10',
                cpname: 'Plano A',
                order: 2,
                content: 'Geometria plana',
                edid: '5',
                edname: 'Matemática',
              },
            ],
            classContents: {
              '3': {
                available: true,
                diary: 'Resumo dia 3',
                contents: ['101'],
                students: {},
              },
            },
          }),
        });
      }

      return route.fulfill({
        status: 200,
        contentType: 'text/html; charset=UTF-8',
        body: JSON.stringify({
          valid: false,
          error: 'Nenhuma aula cadastrada para este mês.',
        }),
      });
    });

    await page.goto('/?r=classdiary/classes/classContents');

    const classroomSelect = page.locator('select#classroom');
    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      classroomSelect.selectOption('9001', { force: true }),
    ]);

    const monthSelect = page.locator('select#month');
    await expect(monthSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    // 1) Carrega com courseClasses -> verifica optgroup, opção selecionada e select2
    await Promise.all([
      page.waitForResponse((r) => /getClassContents/i.test(r.url())),
      monthSelect.selectOption('2026-3', { force: true }),
    ]);

    const select = page.locator('#class-contents tbody tr[day="3"] select.course-classes-select');
    await expect(select.locator('optgroup[label="Matemática"] option')).toHaveCount(2);
    await expect(select).toHaveValues(['101']);
    await expect(page.locator('#class-contents tbody tr[day="3"] .select2-search-choice')).toContainText(
      'Frações básicas',
    );

    // 2) Segunda carga retorna valid:false -> exibe badge de erro e oculta botão salvar
    await Promise.all([
      page.waitForResponse((r) => /getClassContents/i.test(r.url())),
      monthSelect.selectOption('2026-4', { force: true }),
    ]);

    await expect(page.locator('#error-badge')).toContainText('Nenhuma aula cadastrada para este mês.');
    await expect(page.locator('#save')).toHaveClass(/hide/);

    expect(issues, 'erros de JS registrados no fluxo de edição').toEqual([]);
  });
});

test.describe('Diário de classe: validação de aulas ministradas (coordenador)', () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  async function loginAs(page: Page, user: string): Promise<void> {
    await page.goto('/?r=site/login');
    await page.locator('#LoginForm_username').fill(user);
    await page.locator('#LoginForm_password').fill(process.env.TAG_TEST_PASSWORD ?? '');
    await page.locator('#LoginForm_year').selectOption(process.env.TAG_TEST_YEAR ?? '2026');
    await page.getByRole('button', { name: 'Entrar' }).click();
    await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'load' });
  }

  test('coordenador vê grade somente leitura, badges e modal readonly @smoke', async ({ page, issues }) => {
    await loginAs(page, 'teste_coordinator');

    const response = await page.goto('/?r=classdiary/classes/validateClassContents');
    expect(response?.status(), 'status HTTP de classdiary/classes/validateClassContents').toBeLessThan(400);

    // 1) Leituras reais na turma 9001 -> Março/2026
    const classroomSelect = page.locator('select#classroom');
    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      classroomSelect.selectOption('9001', { force: true }),
    ]);

    const monthSelect = page.locator('select#month');
    await expect(monthSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    await Promise.all([
      page.waitForResponse((r) => /getClassContents/i.test(r.url()) && r.status() < 400),
      monthSelect.selectOption('2026-3', { force: true }),
    ]);

    const table = page.locator('#class-contents');
    await expect(table).toBeVisible({ timeout: 15_000 });
    await expect(table.locator('tbody tr.day-row')).toHaveCount(8);
    // Modo validação não renderiza select2 nem botão #save, mas exibe #print-button (#1435)
    await expect(table.locator('select.course-classes-select')).toHaveCount(0);
    await expect(page.locator('#save')).toHaveCount(0);
    await expect(page.locator('#print-button')).toBeVisible();

    // Abre modal e confirma readonly no diário geral e no diário do aluno
    await table.locator('tbody tr.day-row').first().locator('.classroom-diary-button').click();
    const modal = page.locator('#js-classroomdiary');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.classroom-diary-textarea')).toHaveAttribute('readonly', '');
    await expect(modal.locator('.js-student-classroom-diary').first()).toHaveAttribute('readonly', '');
    await modal.locator('button[data-dismiss="modal"]').first().click();
    await expect(modal).toBeHidden();

    // 2) Valida badges de conteúdo preenchido e dia sem aula via stub
    await page.route(/[?&]r=classdiary\/classes\/getClassContents(&|$)/i, (route) =>
      route.fulfill({
        status: 200,
        contentType: 'text/html; charset=UTF-8',
        body: JSON.stringify({
          valid: true,
          totalClasses: 2,
          totalClassContents: 1,
          courseClasses: [
            {
              id: '201',
              cpid: '20',
              cpname: 'Plano B',
              order: 3,
              content: 'Leitura guiada',
              edid: '7',
              edname: 'Português',
            },
          ],
          classContents: {
            '5': {
              available: true,
              diary: '',
              contents: ['201'],
              students: {},
            },
            '6': {
              available: true,
              diary: '',
              contents: [],
              students: {},
            },
          },
        }),
      }),
    );

    await Promise.all([
      page.waitForResponse((r) => /getClassContents/i.test(r.url())),
      monthSelect.selectOption('2026-4', { force: true }),
    ]);

    await expect(table.locator('tbody tr[day="5"]')).toContainText('Leitura guiada');
    await expect(table.locator('tbody tr[day="5"]')).toContainText('Plano B');
    await expect(table.locator('tbody tr[day="6"]')).toContainText('Nenhuma aula ministrada neste dia');

    expect(issues, 'erros de JS registrados no fluxo de edição').toEqual([]);
  });
});
