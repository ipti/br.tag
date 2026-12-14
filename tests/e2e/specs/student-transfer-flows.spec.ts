import { test, expect } from '../support/guard';

// R4-STUDENT-20: fluxos da tela de transferência de aluno (carregar turmas da escola de destino e validar data).
// Não submete a transferência (a gravação é coberta pelo golden master R4-STUDENT-07).
test.describe('Student: transferência de aluno', () => {
  test('escolher escola habilita turmas de destino e data inválida exibe erro @smoke', async ({ page }) => {
    // Abre a lista para localizar o id do primeiro aluno do seed sem depender de id fixo.
    const listResponse = await page.goto('/?r=student/student/index');
    expect(listResponse?.status()).toBeLessThan(400);
    await page.locator('#student-identification-table tbody tr').first().waitFor({ timeout: 15_000 });

    const editHref = await page.locator('#student-identification-table tbody a#student-edit').first().getAttribute('href');
    const idMatch = editHref?.match(/[?&]id=(\d+)/);
    expect(idMatch?.[1], 'id do aluno do seed na lista').toBeTruthy();

    const transferResponse = await page.goto(`/?r=student/student/transfer&id=${idMatch?.[1]}`);
    expect(transferResponse?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const schoolSelect = page.locator('select#StudentEnrollment_school_inep_id_fk');
    const classroomSelect = page.locator('select#StudentEnrollment_classroom_fk');
    await expect(classroomSelect).toBeDisabled();

    const firstSchoolValue = await schoolSelect
      .locator('option[value]:not([value=""])')
      .first()
      .getAttribute('value');
    expect(firstSchoolValue, 'escola de destino disponível').toBeTruthy();

    await Promise.all([
      page.waitForResponse((res) => /getTransferClassrooms/i.test(res.url()) && res.ok()),
      schoolSelect.selectOption(firstSchoolValue as string, { force: true }),
    ]);

    await expect(classroomSelect).toBeEnabled();

    const dateInput = page.locator('#StudentEnrollment_transfer_date');
    await dateInput.fill('31/02/2026');
    await dateInput.blur();

    await expect(page.locator('#transfer-form')).toContainText('Informe uma data válida no formato Dia/Mês/Ano.');
  });
});
