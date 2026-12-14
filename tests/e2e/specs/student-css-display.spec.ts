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
});
