import { test, expect } from '../support/guard';
import ids from '../seed/ids.json';

// R4-STUDENT-29: valida o display final dos elementos mostrados/escondidos por JS nos formulários de IMC e matrícula.
test.describe('Student: display final de escondidos após limpeza de CSS', () => {
  test('formulário de IMC preserva display flex nos botões .prev, .next e .last @smoke', async ({
    page,
  }) => {
    const response = await page.goto(`/?r=student/studentimc/create&studentId=${ids.studentId}`);
    expect(response?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const prevBtn = page.locator('#student-imc-form .show--desktop .prev');
    const nextBtn = page.locator('#student-imc-form .show--desktop .next');
    const lastBtn = page.locator('#student-imc-form .show--desktop .last');

    await expect(prevBtn).toBeHidden();
    await expect(lastBtn).toBeHidden();
    await expect(nextBtn).toBeVisible();
    await expect(nextBtn).toHaveCSS('display', 'flex');

    await nextBtn.click();

    await expect(nextBtn).toBeHidden();
    await expect(prevBtn).toBeVisible();
    await expect(prevBtn).toHaveCSS('display', 'flex');
    await expect(lastBtn).toBeVisible();
    await expect(lastBtn).toHaveCSS('display', 'flex');
  });

  test('formulário de matrícula preserva display block em #transport_type ao alternar transporte público @smoke', async ({
    page,
  }) => {
    const response = await page.goto(`/?r=student/enrollment/update&id=${ids.enrollmentId}`);
    expect(response?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    const publicTransport = page.locator('#StudentEnrollment_public_transport');
    const transportType = page.locator('#transport_type');

    if (await publicTransport.isChecked()) {
      await publicTransport.uncheck();
    }
    await expect(transportType).toBeHidden();

    await publicTransport.check();
    await expect(transportType).toBeVisible();
    await expect(transportType).toHaveCSS('display', 'block');
  });

  test('formulário do aluno preserva display de .tab-content, #civilName, #cpfStudents, .prev, .last, .new-enrollment-form e .others-text-box @smoke', async ({
    page,
  }) => {
    const response = await page.goto('/?r=student/student/create');
    expect(response?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    // .tab-content visível como block ao carregar
    await expect(page.locator('#student .tab-content')).toBeVisible();
    await expect(page.locator('#student .tab-content')).toHaveCSS('display', 'block');

    // Nome civil (#civilName) e CPF (#cpfStudents / #cpfReasonStudents)
    await expect(page.locator('#civilName')).toBeHidden();
    await page.locator('#show-student-civil-name').check();
    await expect(page.locator('#civilName')).toBeVisible();
    await expect(page.locator('#civilName')).toHaveCSS('display', 'block');

    await expect(page.locator('#cpfStudents')).toBeHidden();
    await page.locator('#show-cpf-reason').check();
    await expect(page.locator('#cpfStudents')).toBeVisible();
    await expect(page.locator('#cpfStudents')).toHaveCSS('display', 'block');
    await expect(page.locator('#cpfReasonStudents')).toBeHidden();

    // Botão .prev (display: flex ao avançar aba)
    const prevBtn = page.locator('#student .prev').first();
    await expect(prevBtn).toBeHidden();
    await page.locator('#student .next').first().click();
    await expect(prevBtn).toBeVisible();
    await expect(prevBtn).toHaveCSS('display', 'flex');

    // Aba de matrícula: .new-enrollment-form preserva display: flex
    await page.locator('#tab-student-enrollment a').click();
    const firstEnrollmentRow = page.locator('#student .row.new-enrollment-form').first();
    await expect(firstEnrollmentRow).toBeHidden();
    await page.locator('#new-enrollment-button').click();
    await expect(firstEnrollmentRow).toBeVisible();
    await expect(firstEnrollmentRow).toHaveCSS('display', 'flex');

    // Aba de saúde: .last.save-student e .others-text-box preservam display: flex
    await page.locator('#tab-student-health a').click();
    await expect(page.locator('#student .last.save-student').first()).toBeVisible();
    await expect(page.locator('#student .last.save-student').first()).toHaveCSS('display', 'flex');

    const firstOthersBox = page.locator('#student .row.others-text-box').first();
    await expect(firstOthersBox).toBeHidden();
    await page.locator('#student #others-check').first().check();
    await expect(firstOthersBox).toBeVisible();
    await expect(firstOthersBox).toHaveCSS('display', 'flex');
  });
});
