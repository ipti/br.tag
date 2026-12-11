import { test, expect } from '../support/guard';

// R4-CLASSDIARY-21: fluxos da tela de frequencia (gestor/coordenacao: classdiary/classes/frequency).
// Escrito contra o JS antigo (app/modules/classdiary/resources/legacy/classes/frequency/_initialization.js)
// e validado igual contra o JS novo (frontend/pages/classdiary/frequency.js), comparando os corpos de POST.
//
// As leituras (`getMonthsAndDisciplines` e `getFrequency` da turma 9001) batem no servidor real.
// Os POSTs de gravacao (`saveFrequency` e `saveJustification`) sao interceptados para capturar o corpo exato
// sem gravar linhas na tabela `log` (o que alteraria "Atividades Recentes" no snapshot `home @visual`).
test.describe('Diário de classe: frequência (gestor/coordenação)', () => {
  test('turma 9001 -> Março/2026 -> falta individual, justificativa, checkbox geral e desmarcação @smoke', async ({
    page,
    issues,
  }) => {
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

    // 1) Seleciona turma 9001 (etapa menor) -> carrega meses do servidor real
    const classroomSelect = page.locator('select#classroom');
    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url()) && r.status() < 400),
      classroomSelect.selectOption('9001', { force: true }),
    ]);

    const monthSelect = page.locator('select#month');
    await expect(monthSelect.locator('option[value="2026-3"]')).toHaveText('Março/2026', { timeout: 15_000 });

    // 2) Seleciona Março/2026 -> carrega grade real com 5 alunos
    await Promise.all([
      page.waitForResponse((r) => /getFrequency/i.test(r.url()) && r.status() < 400),
      monthSelect.selectOption('2026-3', { force: true }),
    ]);

    const table = page.locator('#frequency-container table.table-frequency');
    await expect(table).toBeVisible({ timeout: 15_000 });
    await expect(table.locator('tbody tr')).toHaveCount(5);

    // 3) Marca falta individual no primeiro aluno habilitado
    const firstCheckbox = table.locator('tbody .frequency-checkbox:not([disabled])').first();
    const studentId = (await firstCheckbox.getAttribute('studentid')) ?? '';
    const day = (await firstCheckbox.getAttribute('day')) ?? '';
    const schedule = (await firstCheckbox.getAttribute('schedule')) ?? '';
    expect(studentId).not.toBe('');

    await Promise.all([
      page.waitForResponse((r) => /saveFrequency/i.test(r.url())),
      firstCheckbox.check(),
    ]);

    expect(saveFrequencyPosts).toHaveLength(1);
    const individualBody = new URLSearchParams(saveFrequencyPosts[0]);
    expect(individualBody.get('classroomId')).toBe('9001');
    expect(individualBody.get('studentId')).toBe(studentId);
    expect(individualBody.get('day')).toBe(day);
    expect(individualBody.get('month')).toBe('3');
    expect(individualBody.get('year')).toBe('2026');
    expect(individualBody.get('schedule')).toBe(schedule);
    expect(individualBody.get('fault')).toBe('1');

    // 4) Ícone de justificativa aparece -> abre modal, digita texto com <b>x</b> e aspas, salva
    const firstCell = firstCheckbox.locator('..');
    const justificationIcon = firstCell.locator('.frequency-justification-icon');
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
    await expect(justificationIcon).toHaveAttribute('data-original-title', justificationText);

    // 5) Marca checkbox geral do dia -> POST sem studentId e marca os 5 alunos
    const generalCheckbox = table.locator('thead .frequency-checkbox-general .frequency-checkbox:not([disabled])').first();
    const generalDay = (await generalCheckbox.getAttribute('day')) ?? '';
    const generalSchedule = (await generalCheckbox.getAttribute('schedule')) ?? '';

    await Promise.all([
      page.waitForResponse((r) => /saveFrequency/i.test(r.url())),
      generalCheckbox.check(),
    ]);

    expect(saveFrequencyPosts).toHaveLength(2);
    const generalBody = new URLSearchParams(saveFrequencyPosts[1]);
    expect(generalBody.get('classroomId')).toBe('9001');
    expect(generalBody.get('studentId')).toBeNull();
    expect(generalBody.get('day')).toBe(generalDay);
    expect(generalBody.get('schedule')).toBe(generalSchedule);
    expect(generalBody.get('fault')).toBe('1');

    const dayCheckboxes = table.locator(`tbody .frequency-checkbox[day="${generalDay}"][schedule="${generalSchedule}"]`);
    await expect(dayCheckboxes).toHaveCount(5);
    for (let i = 0; i < 5; i++) {
      await expect(dayCheckboxes.nth(i)).toBeChecked();
    }

    // 6) Desmarca checkbox geral -> fault=0 e limpa os 5 alunos
    await Promise.all([
      page.waitForResponse((r) => /saveFrequency/i.test(r.url())),
      generalCheckbox.uncheck(),
    ]);
    expect(saveFrequencyPosts).toHaveLength(3);
    expect(new URLSearchParams(saveFrequencyPosts[2]).get('fault')).toBe('0');
    for (let i = 0; i < 5; i++) {
      await expect(dayCheckboxes.nth(i)).not.toBeChecked();
    }

    expect(issues, 'erros de JS registrados no fluxo de frequência').toEqual([]);
  });

  test('etapa maior (disciplinas) e erro valid:false (stub) @smoke', async ({ page, issues }) => {
    await page.route(/[?&]r=classdiary\/classes\/getMonthsAndDisciplines(&|$)/i, (route) =>
      route.fulfill({
        status: 200,
        contentType: 'text/html; charset=UTF-8',
        body: JSON.stringify({
          valid: true,
          isMinor: false,
          months: [{ id: '2026-3', name: 'Março/2026' }],
          disciplines: [{ id: 3, name: 'Matemática' }],
        }),
      }),
    );

    await page.route(/[?&]r=classdiary\/classes\/getFrequency(&|$)/i, (route) =>
      route.fulfill({
        status: 200,
        contentType: 'text/html; charset=UTF-8',
        body: JSON.stringify({
          valid: false,
          error: 'Mês/Ano e Disciplina sem aula no Quadro de Horário.',
        }),
      }),
    );

    const response = await page.goto('/?r=classdiary/classes/frequency');
    expect(response?.status()).toBeLessThan(400);

    await Promise.all([
      page.waitForResponse((r) => /getMonthsAndDisciplines/i.test(r.url())),
      page.locator('select#classroom').selectOption('9001', { force: true }),
    ]);

    await expect(page.locator('.disciplines-container')).toBeVisible();
    await expect(page.locator('select#disciplines option[value="3"]')).toHaveText('Matemática');

    await page.locator('select#month').selectOption('2026-3', { force: true });
    await Promise.all([
      page.waitForResponse((r) => /getFrequency/i.test(r.url())),
      page.locator('select#disciplines').selectOption('3', { force: true }),
    ]);

    await expect(page.locator('.alert-incomplete-data')).toBeVisible();
    await expect(page.locator('.alert-incomplete-data')).toContainText('sem aula no Quadro de Horário');
    await expect(page.locator('#frequency-container')).toBeHidden();
    expect(issues, 'erros de JS registrados no fluxo de etapa maior/erro').toEqual([]);
  });
});
