import { test, expect } from '../support/guard';

// R4-STUDENT-22: fluxos do formulário de matrícula (tela de matrícula e aba de matrícula do aluno).
// Não submete a matrícula nem executa exclusão real (usa page.route para interceptar checkEnrollmentDelete/delete).
test.describe('Student: formulário de matrícula', () => {
  test('modalidade->etapa, status 13, validações de envio e exclusão por POST na aba de matrícula @smoke', async ({
    page,
  }) => {
    // 1. Localiza um aluno do seed pela lista.
    const listResponse = await page.goto('/?r=student/student/index');
    expect(listResponse?.status()).toBeLessThan(400);
    await page.locator('#student-identification-table tbody tr').first().waitFor({ timeout: 15_000 });

    const editHref = await page.locator('#student-identification-table tbody a#student-edit').first().getAttribute('href');
    const idMatch = editHref?.match(/[?&]id=(\d+)/);
    expect(idMatch?.[1], 'id do aluno do seed').toBeTruthy();

    // 2. Abre a ficha do aluno e entra na aba de matrícula para testar exclusão interceptada (POST) e localizar link de edição de matrícula.
    const studentUpdateResp = await page.goto(`/?r=student/student/update&id=${idMatch?.[1]}`);
    expect(studentUpdateResp?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');

    await page.locator('#tab-student-enrollment a').click();
    await expect(page.locator('#student-enrollment')).toHaveClass(/active/);

    const deleteLink = page.locator('#student-enrollment #delete-enrollment').first();
    if ((await deleteLink.count()) > 0) {
      let deleteMethod = '';
      await page.route('**/*checkEnrollmentDelete*', (route) =>
        route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({ block: false, message: 'Confirmar exclusão simulada?' }),
        }),
      );
      await page.route('**/*enrollment/delete*', (route) => {
        deleteMethod = route.request().method();
        return route.fulfill({ status: 200, contentType: 'text/plain', body: 'OK' });
      });

      await deleteLink.click();
      const dialog = page.locator('dialog.t-dialog');
      await expect(dialog).toBeVisible();
      await dialog.locator('button', { hasText: 'Excluir' }).click();
      await expect.poll(() => deleteMethod).toBe('POST');

      await page.unroute('**/*checkEnrollmentDelete*');
      await page.unroute('**/*enrollment/delete*');
    }

    // 3. Abre a tela dedicada de edição de matrícula (se houver matrícula listada no aluno).
    const enrollmentEditLink = page.locator('#student-enrollment a[href*="enrollment/update"]').first();
    if ((await enrollmentEditLink.count()) > 0) {
      const enrollmentHref = await enrollmentEditLink.getAttribute('href');
      expect(enrollmentHref).toBeTruthy();

      const enrollResp = await page.goto(enrollmentHref as string);
      expect(enrollResp?.status()).toBeLessThan(400);
      await page.waitForLoadState('networkidle');

      // Troca modalidade (#Stage) e aguarda getmodalities.
      const stageSelect = page.locator('select#Stage');
      await Promise.all([
        page.waitForResponse((res) => /getmodalities/i.test(res.url()) && res.ok()),
        stageSelect.selectOption('1', { force: true }),
      ]);

      // Status 13 mostra #transferDiv e #readmissionDiv.
      await page.locator('select#StudentEnrollment_status').selectOption('13', { force: true });
      await expect(page.locator('#transferDiv')).not.toHaveClass(/hide/);
      await expect(page.locator('#readmissionDiv')).not.toHaveClass(/hide/);

      // Data inválida exibe erro no focusout.
      const dateInput = page.locator('#StudentEnrollment_enrollment_date');
      await dateInput.fill('31/02/2026');
      await dateInput.blur();
      await expect(page.locator('#student-enrollment-form')).toContainText(
        'Informe uma data válida no formato Dia/Mês/Ano.',
      );

      // Data vazia + transporte sem responsável bloqueia envio sem submeter.
      await dateInput.fill('');
      const publicTransport = page.locator('#StudentEnrollment_public_transport');
      if (!(await publicTransport.isChecked())) {
        await publicTransport.check();
      }
      await page.locator('.save-enrollment').first().click();
      await expect(page.locator('.enrollment-error')).toBeVisible();
      await expect(page.locator('.enrollment-error')).toContainText('Data de Ingresso na Escola');
    }
  });
});
