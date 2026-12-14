import { test, expect } from '../support/guard';

// R4-STUDENT-21: fluxos do acompanhamento de saúde (lista de alunos por turma e formulário de IMC).
test.describe('Student: acompanhamento de saúde (IMC)', () => {
  test('lista de saúde filtra por turma, exibe botão de relatório e formulário calcula IMC/alergias/abas @smoke', async ({
    page,
  }) => {
    const listResponse = await page.goto('/?r=student/studentimc/studentIndex');
    expect(listResponse?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const classroomSelect = page.locator('select#classroom.js-classroom');
    const firstClassroomValue = await classroomSelect
      .locator('option[value]:not([value=""])')
      .first()
      .getAttribute('value');
    expect(firstClassroomValue, 'turma disponível na lista de saúde').toBeTruthy();

    await Promise.all([
      page.waitForResponse((res) => /renderStudentTable/i.test(res.url()) && res.ok()),
      classroomSelect.selectOption(firstClassroomValue as string, { force: true }),
    ]);

    const reportLink = page.locator('.js-report-button a');
    await expect(reportLink).toBeVisible();
    await expect(reportLink).toHaveAttribute('href', new RegExp(`classroomId=${firstClassroomValue}`));

    // Localiza um aluno do seed pela própria tabela carregada para abrir o formulário de criação de IMC.
    const studentLink = page.locator('.js-studentTable a[href*="studentId="]').first();
    const studentHref = await studentLink.getAttribute('href');
    const studentMatch = studentHref?.match(/[?&]studentId=(\d+)/);
    expect(studentMatch?.[1], 'id do aluno do seed na tabela de saúde').toBeTruthy();

    const formResponse = await page.goto(`/?r=student/studentimc/create&studentId=${studentMatch?.[1]}`);
    expect(formResponse?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const heightInput = page.locator('.js-height');
    const weightInput = page.locator('.js-weight');
    const imcInput = page.locator('.js-imc');

    await heightInput.fill('160abc');
    await expect(heightInput).toHaveValue('160');

    await weightInput.fill('64.0kg');
    await expect(weightInput).toHaveValue('64.0');
    await expect(imcInput).toHaveValue('25.00');

    // Troca para a aba "Doenças e Distúrbios" e testa toggles de alergia.
    await page.locator('#tab-student-diseases a').click();
    await expect(page.locator('#student-diseases')).toHaveClass(/active/);

    const allergyToggle = page.locator('.js-food-allergies-toggle');
    const allergyDetail = page.locator('.js-food-allergies-detail');
    if (!(await allergyToggle.isChecked())) {
      await allergyToggle.check();
    }
    await expect(allergyDetail).not.toHaveClass(/hide/);

    // Volta para a primeira aba sem submeter o formulário.
    await page.locator('#tab-student-imc a').click();
    await expect(page.locator('#student-imc')).toHaveClass(/active/);
  });
});
