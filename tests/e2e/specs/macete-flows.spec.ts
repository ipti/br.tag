import type { Locator, Page } from '@playwright/test';
import { test, expect } from '../support/guard';

// R3-MACETE-01: fluxos do MACETE no navegador de verdade. O smoke de cada tela (pageerror e console.error) e o visual
// estão em macete.spec.ts; aqui se exercita o JS do módulo (abas, etapa e componente, busca de habilidade, editor Quill,
// modal de modelos, resumo do plano no registro, meses e dias, exclusão) e o que ele grava no formulário.
//
// O spec foi escrito contra o JS antigo (app/modules/macete/resources) e passa igual contra o novo
// (frontend/pages/macete): ele só depende de ids, classes `js-macete-*` e do texto que a tela mostra, nunca de como o
// JS foi escrito. Os dados são criados pela própria tela, porque o seed só liga o TASK_MACETE.
//
// As rotas de habilidade, meses e dias respondem com JSON fixo: o seed não traz habilidades da BNCC nem calendário
// escolar. Os formatos são os dos controllers (AbilityController::actionSearch, LessonsrecordController::actionGetMonths
// e actionGetDays).
test.describe.configure({ mode: 'serial' });

/** 1º ano do fundamental: a etapa da turma 9001 do seed (tests/e2e/seed/generate-fixtures.mjs). */
const STAGE_ID = '14';
const CLASSROOM_ID = '9001';
const CLASSROOM_NAME = '1º Ano A';
// O sufixo deixa os nomes únicos a cada execução: num banco que já rodou a suíte, o plano e o modelo antigos continuam lá.
const RUN = Date.now().toString(36);
const PLAN_NAME = `Plano E2E MACETE ${RUN}`;
const TEMPLATE_NAME = `Modelo E2E MACETE ${RUN}`;
const TEMPLATE_CODE = `MOD-${RUN}`;
const LESSON_DATE = '03/03/2026';
const LESSON_DATE_DB = '2026-03-03';

/** Id do plano criado pelo primeiro teste (os outros dependem dele e o último o apaga). */
let planId = '';

const ABILITY = { id: 9101, code: 'EF01LP01', description: 'Habilidade fictícia da suíte E2E' };

/** O select2 3 esconde o `<select>` original; `force` pula a checagem de visibilidade e ainda dispara `change`. */
async function choose(select: Locator, option: string | { label: string }): Promise<void> {
  await select.selectOption(option, { force: true });
}

/** Responde a uma rota do módulo (`?r=macete/...`) com JSON fixo. */
async function mockJson(page: Page, route: string, body: unknown): Promise<void> {
  const pattern = new RegExp(`[?&]r=${route.replace(/\//g, '\\/')}(&|$)`);
  await page.route(pattern, (request) => request.fulfill({ contentType: 'application/json', body: JSON.stringify(body) }));
}

/** Abre uma rota do Yii (o `?r=` fica só aqui, no teste). */
async function open(page: Page, route: string, query: Record<string, string> = {}): Promise<void> {
  const params = new URLSearchParams({ r: route, ...query });
  const response = await page.goto(`/?${params.toString().replace(/%2F/g, '/')}`);
  expect(response?.status(), `status HTTP de ${route}`).toBeLessThan(400);
  await page.waitForLoadState('networkidle');
}

/** Confirma o `confirm` da tela, seja o nativo do navegador, seja o `<dialog>` do design system. */
async function acceptConfirm(page: Page, trigger: () => Promise<void>): Promise<void> {
  let native = false;
  page.once('dialog', (dialog) => {
    native = true;
    void dialog.accept();
  });
  await trigger();
  if (native) return;
  const confirm = page.locator('dialog.t-dialog[open] .t-dialog__confirm');
  await confirm.waitFor({ timeout: 5_000 });
  await confirm.click();
}

/** Busca uma habilidade pelo select2 (3.4) do `<input type="hidden">` e escolhe o primeiro resultado. */
async function pickAbility(page: Page, term: string): Promise<void> {
  const container = page.locator(
    'xpath=//input[contains(@class,"js-macete-ability-search")]/preceding-sibling::div[contains(@class,"select2-container")]',
  );
  await container.locator('.select2-choice').click();
  await page.locator('.select2-drop-active .select2-input').fill(term);
  await page.locator('.select2-results .select2-result-selectable').first().click();
}

/** Escolhe etapa e componente da primeira linha do plano e espera os componentes da etapa chegarem do servidor. */
async function pickStageAndDiscipline(page: Page): Promise<string> {
  const row = page.locator('.js-macete-stage-component-row').first();
  const disciplines = row.locator('select.js-macete-stage-component-discipline');
  await choose(row.locator('select.js-macete-stage-component-stage'), STAGE_ID);
  await expect(disciplines.locator('option')).not.toHaveCount(1);
  const firstReal = await disciplines.locator('option[value]:not([value=""])').first().getAttribute('value');
  expect(firstReal, 'a etapa tem ao menos um componente curricular').toBeTruthy();
  await choose(disciplines, firstReal as string);
  return firstReal as string;
}

/** Apaga no servidor (POST autenticado, como o botão da lista) o que o teste criou, para não sobrar dado nas telas do visual. */
async function removeOnServer(page: Page, route: string, id: string): Promise<void> {
  const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
  const response = await page.request.post(`/?r=${route}&id=${id}`, {
    headers: { 'X-CSRF-Token': token ?? '', 'X-Requested-With': 'XMLHttpRequest' },
  });
  expect(response.ok(), `POST ${route}`).toBe(true);
}

/** Entra como outro usuário de teste (a senha é a de TAG_TEST_PASSWORD, a mesma do seed). Só o administrador cria modelos. */
async function loginAs(page: Page, user: string): Promise<void> {
  await page.goto('/?r=site/login');
  await page.locator('#LoginForm_username').fill(user);
  await page.locator('#LoginForm_password').fill(process.env.TAG_TEST_PASSWORD ?? '');
  await page.locator('#LoginForm_year').selectOption(process.env.TAG_TEST_YEAR ?? '2026');
  await page.getByRole('button', { name: 'Entrar' }).click();
  await page.waitForURL((url) => !url.search.includes('site/login'), { timeout: 30_000, waitUntil: 'commit' });
}

async function typeInEditor(editor: Locator, text: string): Promise<void> {
  await editor.click();
  await editor.pressSequentially(text);
}

async function lastTab(page: Page): Promise<void> {
  await page.locator('.js-macete-next').first().click();
  await page.locator('.js-macete-next').first().click();
  await expect(page.locator('.js-macete-save').first()).toBeVisible();
}

test.describe('MACETE: plano de aula', () => {
  test('formulário: abas, etapa e componente, habilidade, editor e salvar @smoke', async ({ page }) => {
    await mockJson(page, 'macete/ability/search', [ABILITY]);
    await open(page, 'macete/lessonsplan/create');

    // abas: começa na primeira, sem "Voltar" e sem "Salvar"
    await expect(page.locator('#macete-identification')).toBeVisible();
    await expect(page.locator('#macete-methodology')).toBeHidden();
    await expect(page.locator('.js-macete-prev').first()).toBeHidden();
    await expect(page.locator('.js-macete-next').first()).toBeVisible();
    await expect(page.locator('.js-macete-save').first()).toBeHidden();

    // um plano novo nasce com uma linha de etapa/componente
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(1);
    // Defeito conhecido, mantido de propósito: o resumo conta a linha vazia como uma etapa (ele só ignora o texto
    // "Selecione a etapa", e a opção vazia do servidor é "Selecione o Ano/Série"). Corrigir é decisão de produto.
    await expect(page.locator('.js-macete-summary-stage')).toHaveText('1 etapa');
    await expect(page.locator('.js-macete-summary-abilities')).toHaveText('0 habilidades');

    await page.locator('.js-macete-name').fill(PLAN_NAME);
    await page.locator('.js-macete-unit').fill('II Unidade');
    await expect(page.locator('.js-macete-summary-unit')).toHaveText('II Unidade');

    await pickStageAndDiscipline(page);
    await expect(page.locator('.js-macete-summary-stage')).toHaveText('1 etapa');
    await expect(page.locator('.js-macete-summary-discipline')).not.toHaveText('—');

    // "Adicionar Ano/Série" cria outra linha e "Remover" tira
    await page.locator('.js-macete-add-stage-component').click();
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(2);
    await page.locator('.js-macete-stage-component-row').nth(1).locator('.js-macete-remove-stage-component').click();
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(1);

    // abas: Próximo / Voltar / clique na aba
    await page.locator('.js-macete-next').first().click();
    await expect(page.locator('#macete-methodology')).toBeVisible();
    await expect(page.locator('#macete-identification')).toBeHidden();
    await expect(page.locator('.js-macete-prev').first()).toBeVisible();

    // habilidade: a busca só começa com 3 letras e acrescenta um `abilities[]`
    await pickAbility(page, 'EF0');
    const selected = page.locator('.js-macete-abilities-selected .ability-panel-option');
    await expect(selected).toHaveCount(1);
    await expect(selected.locator('input[name="abilities[]"]')).toHaveValue(String(ABILITY.id));
    await expect(selected).toContainText(`(${ABILITY.code}) ${ABILITY.description}`);
    await expect(page.locator('.js-macete-summary-abilities')).toHaveText('1 habilidade');
    await pickAbility(page, 'EF0');
    await expect(selected, 'a mesma habilidade não entra duas vezes').toHaveCount(1);
    await selected.locator('.js-macete-remove-ability').click();
    await expect(selected).toHaveCount(0);
    await expect(page.locator('.js-macete-summary-abilities')).toHaveText('0 habilidades');

    // editor: o texto digitado vai para o textarea como HTML
    const editor = page.locator('#macete-methodology .ql-editor').first();
    await typeInEditor(editor, 'Objeto de conhecimento E2E');
    const source = page.locator('#macete-methodology textarea.macete-rich-text__source').first();
    await expect(source).toHaveValue('<p>Objeto de conhecimento E2E</p>');

    await page.locator('.js-macete-next').first().click();
    await expect(page.locator('#macete-complementary')).toBeVisible();
    await expect(page.locator('.js-macete-next').first()).toBeHidden();
    await expect(page.locator('.js-macete-save').first()).toBeVisible();
    await page.locator('.js-macete-prev').first().click();
    await expect(page.locator('#macete-methodology')).toBeVisible();
    await page.locator('.js-macete-tab-link[href="#macete-identification"]').click();
    await expect(page.locator('#macete-identification')).toBeVisible();

    await lastTab(page);
    await page.locator('.js-macete-save').first().click();
    await page.waitForURL(/[?&]r=macete\/lessonsplan\/update/);
    await expect(page.locator('.alert-success')).toContainText('Plano MACETE salvo com sucesso');
    planId = new URL(page.url()).searchParams.get('id') ?? '';
    expect(planId, 'id do plano salvo').not.toBe('');
  });

  test('edição: o que foi salvo volta preenchido (etapa, componente e editor) @smoke', async ({ page }) => {
    await open(page, 'macete/lessonsplan/index');
    await page.locator('a', { hasText: PLAN_NAME }).first().click();
    await page.waitForURL(/[?&]r=macete\/lessonsplan\/update/);
    await page.waitForLoadState('networkidle');

    await expect(page.locator('.js-macete-name')).toHaveValue(PLAN_NAME);
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(1);
    await expect(page.locator('select.js-macete-stage-component-stage')).toHaveValue(STAGE_ID);
    await expect(page.locator('select.js-macete-stage-component-discipline')).not.toHaveValue('');
    await expect(page.locator('.js-macete-summary-stage')).toHaveText('1 etapa');

    await page.locator('.js-macete-next').first().click();
    await expect(page.locator('#macete-methodology .ql-editor').first()).toContainText('Objeto de conhecimento E2E');
  });

  test('etapa nova: os campos da etapa só entram no editor depois de escolhida @smoke', async ({ page }) => {
    await open(page, 'macete/lessonsplan/create');
    await page.locator('.js-macete-next').first().click();

    // sem etapa, os campos por etapa ficam escondidos e desabilitados: não ganham editor
    const stageFields = page.locator('.js-macete-stage-field');
    const total = await stageFields.count();
    for (let index = 0; index < total; index += 1) {
      await expect(stageFields.nth(index)).toBeHidden();
      await expect(stageFields.nth(index).locator('textarea, input, select').first()).toBeDisabled();
      await expect(stageFields.nth(index).locator('.ql-editor')).toHaveCount(0);
    }

    await page.locator('.js-macete-prev').first().click();
    await pickStageAndDiscipline(page);
    await page.locator('.js-macete-next').first().click();

    const active = page.locator(`.js-macete-stage-field[data-stage-id="${STAGE_ID}"]`);
    await expect(active.first()).toBeVisible();
    await expect(active.first().locator('.ql-editor').first()).toBeVisible();
  });
});

test.describe('MACETE: modelos (administrador)', () => {
  // o superusuário do storageState não tem o papel de administrador, e só ele vê "Este plano é um modelo"
  test.use({ storageState: { cookies: [], origins: [] } });

  test('modelo: salvar como modelo, trocar a etapa na tela do modelo e usar pelo modal da lista @smoke', async ({ page }) => {
    await loginAs(page, 'teste_admin');
    await open(page, 'macete/lessonsplan/create');
    await page.locator('.js-macete-name').fill(TEMPLATE_NAME);
    await page.locator('#MaceteLessonPlan_code').fill(TEMPLATE_CODE);
    await pickStageAndDiscipline(page);
    await page.locator('.js-macete-is-template').check();
    await lastTab(page);
    await page.locator('.js-macete-save').first().click();
    await page.waitForURL(/[?&]r=macete\/templates\/update/);
    await expect(page.locator('.alert-success')).toContainText('modelo');

    // tela do modelo: os componentes da etapa vêm da rota dos modelos (a configuração da view)
    await page.waitForLoadState('networkidle');
    await expect(page.locator('#macete-lesson-plan-template-form')).toBeVisible();
    await page.locator('.js-macete-add-stage-component').click();
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(2);
    const requested = page.waitForRequest(/[?&]r=macete\/templates\/getDisciplines/);
    await choose(page.locator('select.js-macete-stage-component-stage').nth(1), STAGE_ID);
    await requested;
    await expect(page.locator('select.js-macete-stage-component-discipline').nth(1).locator('option')).not.toHaveCount(1);
    await page.locator('.js-macete-stage-component-row').nth(1).locator('.js-macete-remove-stage-component').click();
    await expect(page.locator('.js-macete-stage-component-row')).toHaveCount(1);
    // o editor também sobe na tela do modelo
    await page.locator('.js-macete-next').first().click();
    await expect(page.locator('#macete-methodology .ql-editor').first()).toBeVisible();

    await open(page, 'macete/lessonsplan/index');
    await page.locator('a[data-target="#js-macete-use-template"]').click();
    const modal = page.locator('#js-macete-use-template');
    await expect(modal).toBeVisible();
    await expect(page.locator('.js-macete-template-loading')).toBeHidden();

    const rows = page.locator('.js-macete-template-results tr');
    await expect(rows.filter({ hasText: TEMPLATE_NAME })).toHaveCount(1);
    await expect(page.locator('.js-macete-template-count')).toContainText('modelo');
    await expect(page.locator('.js-macete-use-template-confirm')).toBeHidden();

    // busca sem acento e sem diferenciar maiúsculas; o filtro por código vale à parte
    await page.locator('#js-macete-template-text').fill(`MODÉLO e2e ${RUN.toUpperCase()}`);
    await expect(rows).toHaveCount(1);
    await page.locator('#js-macete-template-text').fill('palavra que não existe');
    await expect(rows).toHaveCount(0);
    await expect(page.locator('.js-macete-template-count')).toContainText('Nenhum modelo encontrado');
    await page.locator('#js-macete-template-text').fill('');
    await page.locator('#js-macete-template-code').fill(TEMPLATE_CODE.toLowerCase());
    await expect(rows).toHaveCount(1);

    // etapa e componente: o par precisa existir no mesmo modelo
    await choose(page.locator('#js-macete-template-stage'), STAGE_ID);
    await expect(rows.filter({ hasText: TEMPLATE_NAME })).toHaveCount(1);

    await rows.first().click();
    await expect(rows.first()).toHaveClass(/selected/);
    await expect(page.locator('.js-macete-use-template-confirm')).toBeVisible();
    await page.locator('.js-macete-use-template-confirm').click();
    await page.waitForURL(/[?&]r=macete\/lessonsplan\/create&templateId=\d+/);
    await expect(page.locator('.js-macete-name')).toHaveValue(TEMPLATE_NAME);

    await removeOnServer(page, 'macete/templates/delete', new URL(page.url()).searchParams.get('templateId') ?? '');
  });
});

test.describe('MACETE: registro de aula', () => {
  test('formulário: resumo do plano, máscara da data, editor e salvar @smoke', async ({ page }) => {
    await open(page, 'macete/lessonsrecord/create');

    await choose(page.locator('select.js-macete-record-classroom'), CLASSROOM_ID);
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="classroom"]')).toHaveText(CLASSROOM_NAME);

    await choose(page.locator('select.js-macete-plan-select'), { label: PLAN_NAME });
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="theme"]')).toHaveText(PLAN_NAME);
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="stage"]')).not.toHaveText('');
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="discipline"]')).not.toHaveText('');

    // sem plano, o resumo some, mas a turma fica
    await choose(page.locator('select.js-macete-plan-select'), '');
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="theme"]')).toHaveText('');
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="classroom"]')).toHaveText(CLASSROOM_NAME);
    await choose(page.locator('select.js-macete-plan-select'), { label: PLAN_NAME });
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="theme"]')).toHaveText(PLAN_NAME);

    // máscara DD/MM/AAAA
    const date = page.locator('.js-macete-date');
    await date.fill('');
    await date.pressSequentially('03032026');
    await expect(date).toHaveValue(LESSON_DATE);

    const editor = page.locator('.ql-editor').first();
    await typeInEditor(editor, 'Conteúdo trabalhado E2E');
    await expect(page.locator('textarea.macete-rich-text__source').first()).toHaveValue('<p>Conteúdo trabalhado E2E</p>');

    await page.locator('button[type="submit"]').first().click();
    await page.waitForURL(/[?&]r=macete\/lessonsrecord\/day/);
    await expect(page.locator('.alert-success')).toContainText('Registro de aula MACETE salvo com sucesso');
  });

  test('exclusão: confirma, apaga e volta para o dia @smoke', async ({ page }) => {
    await open(page, 'macete/lessonsrecord/day', { classroomId: CLASSROOM_ID, date: LESSON_DATE_DB });
    const planRequests: string[] = [];
    page.on('request', (request) => {
      if (/[?&]r=macete\/lessonsplan\/getPlan/.test(request.url())) planRequests.push(request.url());
    });
    await page.locator('a[href*="lessonsrecord/update"]').first().click();
    await page.waitForURL(/[?&]r=macete\/lessonsrecord\/update/);
    await page.waitForLoadState('networkidle');
    // Comportamento de sempre: abrir um registro que já tem plano não pede o plano de novo (o resumo vem do servidor).
    expect(planRequests, 'pedidos do plano ao abrir o registro').toEqual([]);
    await expect(page.locator('.js-macete-plan-summary [data-summary-field="theme"]')).toHaveText(PLAN_NAME);
    await expect(page.locator('.ql-editor').first()).toContainText('Conteúdo trabalhado E2E');

    // o texto do confirm é o da tela; cancelar não apaga
    let native = false;
    page.once('dialog', (dialog) => {
      native = true;
      void dialog.dismiss();
    });
    await page.locator('.js-macete-delete-record').first().click();
    if (!native) {
      await page.locator('dialog.t-dialog[open] .t-dialog__cancel').click();
    }
    await expect(page).toHaveURL(/[?&]r=macete\/lessonsrecord\/update/);

    await acceptConfirm(page, () => page.locator('.js-macete-delete-record').first().click());
    await page.waitForURL(/[?&]r=macete\/lessonsrecord\/day/);
    // O aviso de sucesso não aparece: o POST da exclusão segue o redirecionamento do servidor e já consome o aviso
    // (comportamento de sempre). O que se confere é que o registro saiu da lista do dia.
    await expect(page.locator('a[href*="lessonsrecord/update"]')).toHaveCount(0);
  });

  test('lista: turma, meses e dias (com os meses e os dias respondidos pelo servidor) @smoke', async ({ page }) => {
    await open(page, 'macete/lessonsrecord/index');

    // turma sem calendário escolar: o servidor diz o motivo e a tela mostra. O seed agora tem calendário
    // (R4-CLASSDIARY-05), então a resposta do servidor para esse caso é simulada, com a mesma mensagem do controller.
    await mockJson(page, 'macete/lessonsrecord/getMonths', {
      valid: false,
      error: 'A turma está sem Calendário Escolar vinculado.',
    });
    await choose(page.locator('#macete-record-classroom'), CLASSROOM_ID);
    await expect(page.locator('#macete-record-error')).toBeVisible();
    await expect(page.locator('#macete-record-error')).toContainText('Calendário Escolar');
    await expect(page.locator('#macete-record-month')).toBeDisabled();

    await mockJson(page, 'macete/lessonsrecord/getMonths', {
      valid: true,
      months: [{ month: 3, year: 2026, label: 'Março/2026' }],
    });
    await mockJson(page, 'macete/lessonsrecord/getDays', {
      valid: true,
      classroom_fk: Number(CLASSROOM_ID),
      classroom_name: CLASSROOM_NAME,
      days: [
        { day: 3, date: LESSON_DATE_DB, weekDay: 'Terça-feira', registered: true, records: [{ id: 1, plan: 'A' }, { id: 2, plan: 'B' }] },
        { day: 4, date: '2026-03-04', weekDay: 'Quarta-feira', registered: false, records: [] },
      ],
    });

    await choose(page.locator('#macete-record-classroom'), '');
    await choose(page.locator('#macete-record-classroom'), CLASSROOM_ID);
    await expect(page.locator('#macete-record-error')).toBeHidden();
    await expect(page.locator('#macete-record-month')).toBeEnabled();
    await expect(page.locator('#macete-record-month option')).toHaveText(['Selecione o mês', 'Março/2026']);

    await choose(page.locator('#macete-record-month'), '3-2026');
    const cards = page.locator('#macete-record-days .t-cards');
    await expect(cards).toHaveCount(2);
    await expect(cards.nth(0)).toContainText('Registrada (2)');
    await expect(cards.nth(0)).toContainText('Terça-feira');
    await expect(cards.nth(0)).toContainText(LESSON_DATE);
    await expect(cards.nth(1)).toContainText('Pendente');
    await expect(cards.nth(1)).toContainText('04/03/2026');
    await expect(page.locator('.js-macete-record-subtitle')).toBeVisible();

    const dayHref = new URL(await cards.nth(0).evaluate((a) => (a as HTMLAnchorElement).href));
    expect(dayHref.searchParams.get('r')).toBe('macete/lessonsrecord/day');
    expect(dayHref.searchParams.get('classroomId')).toBe(CLASSROOM_ID);
    expect(dayHref.searchParams.get('date')).toBe(LESSON_DATE_DB);

    const print = page.locator('#macete-record-print');
    await expect(print).toBeVisible();
    const printHref = new URL(await print.evaluate((a) => (a as HTMLAnchorElement).href));
    // o Yii não diferencia maiúsculas no nome da ação: o legado escrevia `MaceteDiaryReport`, a rota gerada é `maceteDiaryReport`
    expect(printHref.searchParams.get('r')?.toLowerCase()).toBe('schoolreport/reports/macetediaryreport');
    expect(printHref.searchParams.get('classroomId')).toBe(CLASSROOM_ID);
    expect(printHref.searchParams.get('month')).toBe('3');
    expect(printHref.searchParams.get('year')).toBe('2026');
    // o relatório recebe a palavra "null" (não vazio) como componente: o legado sempre mandou assim
    expect(printHref.searchParams.get('disciplineId')).toBe('null');

    // trocar a turma limpa meses, dias e o botão de imprimir
    await choose(page.locator('#macete-record-classroom'), '');
    await expect(page.locator('#macete-record-days .t-cards')).toHaveCount(0);
    await expect(print).toBeHidden();
    await expect(page.locator('#macete-record-month')).toBeDisabled();

    // último teste: apaga o plano criado no primeiro
    await removeOnServer(page, 'macete/lessonsplan/delete', planId);
  });
});
