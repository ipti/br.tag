import { test, expect } from '../support/guard';

// R4-STUDENT-23: fluxos do formulário do aluno — parte 1 (identificação, filiação, nacionalidade e ?simple=1).
// Não submete o formulário (gravação coberta pelos golden masters R4-STUDENT-04/05).
test.describe('Student: formulário do aluno (identificação, filiação e nacionalidade)', () => {
  test('valida nome/similares, CPF responsável, filiação, nacionalidade e ?simple=1 abre completo @smoke', async ({
    page,
  }) => {
    // 1. Confirma que ?simple=1 continua abrindo o formulário completo (comportamento atual preservado).
    const simpleResp = await page.goto('/?r=student/student/create&simple=1');
    expect(simpleResp?.status()).toBeLessThan(400);
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#tab-student-documents')).toBeVisible();

    // 2. Nome em maiúsculas + nome parecido via comparestudentname interceptado + clique em #warningNameIcon.
    await page.route('**/*comparestudentname*', (route) =>
      route.fulfill({
        status: 200,
        contentType: 'text/plain',
        body: JSON.stringify({ 'MARIA SOUZA SILVA': 999 }),
      }),
    );

    const nameInput = page.locator('#StudentIdentification_name');
    await nameInput.fill('maria souza silva');
    await nameInput.blur();

    await expect(nameInput).toHaveValue('MARIA SOUZA SILVA');
    await expect(page.locator('#warningNameIcon')).toBeVisible();
    await page.locator('#warningNameIcon').click();
    await expect(page.locator('#registrosSimilares')).toBeVisible();
    await page.locator('#warningNameIcon').click();
    await expect(page.locator('#registrosSimilares')).toBeHidden();

    // Nome inválido marca #errorNameIcon (contrato com .save-student).
    await nameInput.fill('MARIA 1234');
    await nameInput.blur();
    await expect(page.locator('#errorNameIcon')).toBeVisible();

    await page.unroute('**/*comparestudentname*');

    // 3. Nacionalidade: Brasileira (1) habilita UF/cidade e dispara getnations; UF dispara getcities?rt=0.
    const nationalitySelect = page.locator('select#StudentIdentification_nationality');
    const ufSelect = page.locator('select#StudentIdentification_edcenso_uf_fk');
    const citySelect = page.locator('select#StudentIdentification_edcenso_city_fk');

    await Promise.all([
      page.waitForResponse((res) => /getnations/i.test(res.url()) && res.ok()),
      nationalitySelect.selectOption('1', { force: true }),
    ]);
    await expect(ufSelect).toBeEnabled();
    await expect(citySelect).toBeEnabled();

    const firstUfValue = await ufSelect.locator('option[value]:not([value=""])').first().getAttribute('value');
    if (firstUfValue) {
      await Promise.all([
        page.waitForResponse((res) => /getcities/i.test(res.url()) && res.ok()),
        ufSelect.selectOption(firstUfValue, { force: true }),
      ]);
    }

    // Estrangeira (3) desabilita UF/cidade e habilita país de origem.
    await Promise.all([
      page.waitForResponse((res) => /getnations/i.test(res.url()) && res.ok()),
      nationalitySelect.selectOption('3', { force: true }),
    ]);
    await expect(ufSelect).toBeDisabled();
    await expect(page.locator('select#StudentIdentification_edcenso_nation_fk')).toBeEnabled();

    // 4. Filiação (aba 2): selecionar "Mãe e/ou Pai" exibe os campos de filiação e CPF inválido cria #..._error.
    await page.locator('#tab-student-affiliation a').click();
    const filiationSelect = page.locator('select#StudentIdentification_filiation');
    await filiationSelect.selectOption('1', { force: true });
    await expect(page.locator('#StudentIdentification_filiation_1')).toBeVisible();

    const respCpf = page.locator('#StudentIdentification_responsable_cpf');
    await respCpf.fill('11111111111');
    await respCpf.blur();
    await expect(page.locator('#StudentIdentification_responsable_cpf_error')).toBeVisible();

    // 5. Deficiências e recursos (R4-STUDENT-24): marcar deficiência exibe recursos; cegueira desabilita baixa visão; resource_none exclui demais.
    await page.locator('#tab-student-identify a').click();
    const defBox = page.locator('#StudentIdentification_deficiency');
    await defBox.check();
    await expect(page.locator('.resources-container')).toBeVisible();

    await page.locator('#StudentIdentification_deficiency_type_blindness').check();
    await expect(page.locator('#StudentIdentification_deficiency_type_low_vision')).toBeDisabled();
    await page.locator('#StudentIdentification_deficiency_type_blindness').uncheck();
    await expect(page.locator('#StudentIdentification_deficiency_type_low_vision')).toBeEnabled();

    const lector = page.locator('#StudentIdentification_resource_aid_lector');
    const none = page.locator('#StudentIdentification_resource_none');
    await lector.check();
    await none.check();
    await expect(lector).not.toBeChecked();
    await expect(none).toBeChecked();

    // 6. Endereço (R4-STUDENT-25): endereço inválido exibe erro e UF do endereço dispara getcities?rt=2.
    await page.locator('#tab-student-address a').click();
    const addressInput = page.locator('#StudentDocumentsAndAddress_address');
    await addressInput.fill('rua @@@');
    await addressInput.blur();
    await expect(page.locator('#StudentDocumentsAndAddress_address_error')).toBeVisible();

    const addressUf = page.locator('select#StudentDocumentsAndAddress_edcenso_uf_fk');
    const firstAddrUf = await addressUf.locator('option[value]:not([value=""])').first().getAttribute('value');
    if (firstAddrUf) {
      await Promise.all([
        page.waitForResponse((res) => /getcities.*rt=2/i.test(res.url()) && res.ok()),
        addressUf.selectOption(firstAddrUf, { force: true }),
      ]);
    }

    // 7. Envio (.save-student) e botão "Adicionar Matrícula" (R4-STUDENT-26): com campos inválidos, exibe .student-alert sem enviar.
    await page.locator('#tab-student-enrollment a').click();
    await page.locator('#new-enrollment-button').click();
    await expect(page.locator('#new-enrollment-button')).toHaveText('Fechar formulário');
    await expect(page.locator('#StudentEnrollment_enrollment_date')).not.toHaveValue('');

    // Em modo create, o botão `.last` (`.save-student`) só fica visível na última aba (`#tab-student-health`).
    await page.locator('#tab-student-health a').click();
    await page.locator('.save-student:visible').first().click();

    const alertBox = page.locator('.student-alert:not(.js-remove-enrollment-alert)');
    await expect(alertBox).toBeVisible();
    await expect(alertBox).toContainText('Corrija o campo Nome.');
    await expect(alertBox).toContainText('Corrija o campo CPF do Responsável.');

    // 8. Toggles residuais (R4-STUDENT-27): nome social/civil e cor/raça indígena.
    await page.locator('#tab-student-identify a').click();
    await page.locator('#show-student-civil-name').check();
    await expect(page.locator('.student-civil-name')).toBeVisible();
    await page.locator('select#StudentIdentification_color_race').selectOption('5', { force: true });
    await expect(page.locator('.js-is-indigenous')).toBeVisible();
  });
});
