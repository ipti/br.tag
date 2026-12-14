import type { Browser, Locator, Page, Route, TestInfo } from '@playwright/test';
import ids from '../seed/ids.json';
import { test, expect } from '../support/guard';

// R4-CLASSROOM-17: fluxos da turma no navegador, escritos ANTES de migrar o JS (cards 19 e 20) e o CSS (21 e 22).
// O smoke de cada tela (pageerror e console.error) e o visual estão em classroom.spec.ts; aqui se exercita o que o JS do
// formulário e da lista faz: validação e mensagens, máscara e arredondamento dos horários, troca de etapa, tipo de
// atendimento, diálogo de professor e componente, ordem diária, lotes e exclusão.
//
// O spec só depende de ids, classes `js-*` e do texto da tela, nunca de nome de função ou variável global do JS legado,
// para valer igual depois da migração (padrão do MACETE).
//
// Dados: a turma "E2E TURMA <sufixo>" é criada, editada e excluída pelos próprios testes (sufixo único por execução, e
// um `afterAll` apaga a turma se algum teste do meio falhar). A turma 9001 do seed só é LIDA ou reenviada com os mesmos
// valores; a única escrita nela é a ordem diária, e o teste a restaura no fim (a coluna `daily_order` sai de NULL para
// 1..5 na ordem original, e a tela mostra a mesma ordem).
//
// O seed traz `school_stages` (etapas 14, 15 e 16) e `classroom_status` desde o R4-CLASSROOM-17. `ensureStageOptions` ficou
// só como guarda: acrescenta pelo DOM a opção de etapa que faltar (se o seed deixar de trazê-la), sem duplicar as existentes.
//
// As respostas dos POSTs de etapa e de ordem diária são `text/html` sem cabeçalho de JSON, como o controller as devolve:
// o JS legado faz `JSON.parse` do corpo, então um mock com `application/json` o quebraria.
const CLASSROOM_ID = String(ids.classroomId);
const STAGE_FIRST_YEAR = { id: '14', name: '1º Ano (E2E)' };
const STAGE_SECOND_YEAR = { id: '15', name: '2º Ano (E2E)' };
const STAGE_THIRD_YEAR = { id: '16', name: '3º Ano (E2E)' };
const INSTRUCTOR_ID = String(ids.instructorId);
const CALENDAR_ID = String(ids.calendarId);
const CALENDAR_TITLE = 'Calendário Escolar 2026';

// O sufixo deixa o nome único a cada execução: num banco que já rodou a suíte, a turma antiga continuaria na lista.
const RUN = Date.now().toString(36);
const NAME_TYPED = `e2e turma ${RUN}`;
const NAME_SAVED = NAME_TYPED.toUpperCase();
const NAME_EDITED_TYPED = `e2e turma editada ${RUN}`;
const NAME_EDITED_SAVED = NAME_EDITED_TYPED.toUpperCase();

const MSG_CREATED = 'Turma adicionada com sucesso!';
const MSG_UPDATED = 'Turma atualizada com sucesso!';
const MSG_DELETED = 'Turma excluída com sucesso!';
const MSG_HAS_ENROLLMENTS = 'Não foi possível excluir a turma porque existem alunos matriculados.';

/** Id da turma criada pelo primeiro teste do ciclo (os outros dependem dele e o último a apaga). */
let createdId = '';
/** Nome com que a turma está na lista agora (muda na edição). */
let createdName = NAME_SAVED;

/** O `?r=` do Yii fica só aqui. Abre a rota e espera a rede assentar. */
async function open(page: Page, route: string, query: Record<string, string> = {}): Promise<void> {
    const params = new URLSearchParams({ r: route, ...query });
    const response = await page.goto(`/?${params.toString().replace(/%2F/g, '/')}`);
    expect(response?.status(), `status HTTP de ${route}`).toBeLessThan(400);
    await page.waitForLoadState('networkidle');
}

/** O select2 3 esconde o `<select>` original; `force` pula a checagem de visibilidade e ainda dispara `change`. */
async function choose(select: Locator, option: string | string[]): Promise<void> {
    await select.selectOption(option, { force: true });
}

/** Marca ou desmarca um checkbox que o tema estiliza (o `<input>` fica por baixo de um `span`): `force` e `change`. */
async function setChecked(box: Locator, checked: boolean): Promise<void> {
    await box.setChecked(checked, { force: true });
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

/**
 * O formulário monta o select de etapa pelas etapas da escola (`school_stages`), que o seed não tem. Acrescenta as opções que
 * faltam (o valor é o id da etapa do Censo; o servidor só exige que ele exista).
 */
async function ensureStageOptions(page: Page, stages: { id: string; name: string }[]): Promise<void> {
    await page.locator('#Classroom_edcenso_stage_vs_modality_fk').evaluate((select, list) => {
        const field = select as HTMLSelectElement;
        for (const stage of list) {
            if (field.querySelector(`option[value="${stage.id}"]`)) continue;
            const option = document.createElement('option');
            option.value = stage.id;
            option.textContent = stage.name;
            field.appendChild(option);
        }
    }, stages);
}

/**
 * Respostas do POST `updateDisciplinesAndCalendars` (formato do controller: `{disciplines: [{id, name}], calendars: [{id, title}]}`).
 * Etapa 14: o servidor de verdade (o seed tem a matriz do 1º ano). Etapa 15: sem matriz curricular. Etapa 16: com calendário
 * (o seed não liga calendário a etapa). Devolve a lista de etapas pedidas, na ordem.
 */
async function routeStageOptions(page: Page): Promise<string[]> {
    const requested: string[] = [];
    await page.route(/[?&]r=classroom\/default\/updateDisciplinesAndCalendars(&|$)/, async (route) => {
        const stage = new URLSearchParams(route.request().postData() ?? '').get('id') ?? '';
        requested.push(stage);
        if (stage === STAGE_SECOND_YEAR.id) {
            return route.fulfill({
                status: 200,
                contentType: 'text/html; charset=UTF-8',
                body: JSON.stringify({ disciplines: [], calendars: [] }),
            });
        }
        if (stage === STAGE_THIRD_YEAR.id) {
            const body = {
                disciplines: [{ id: 3, name: 'Matemática' }],
                calendars: [{ id: Number(CALENDAR_ID), title: CALENDAR_TITLE }],
            };
            return route.fulfill({ status: 200, contentType: 'text/html; charset=UTF-8', body: JSON.stringify(body) });
        }
        return route.continue();
    });
    return requested;
}

/** Escolhe a etapa e espera a resposta do POST de componentes e calendários; o select volta a ficar habilitado. */
async function chooseStage(page: Page, stageId: string): Promise<void> {
    const select = page.locator('#Classroom_edcenso_stage_vs_modality_fk');
    await Promise.all([
        page.waitForResponse((response) =>
            /[?&]r=classroom\/default\/updateDisciplinesAndCalendars/.test(response.url()),
        ),
        choose(select, stageId),
    ]);
    await expect(select).toBeEnabled();
}

/** Digita um horário (só números) no campo com máscara e sai do campo, como a pessoa faz. */
async function typeTime(field: Locator, digits: string): Promise<void> {
    await field.click();
    await field.press('Control+A');
    await field.pressSequentially(digits);
    await field.press('Tab');
}

/** Os valores que o formulário guarda para hora e minuto (o que vai no POST). */
async function hiddenTime(page: Page, which: 'initial' | 'final'): Promise<[string, string]> {
    const hour = await page.locator(`#Classroom_${which}_hour`).inputValue();
    const minute = await page.locator(`#Classroom_${which}_minute`).inputValue();
    return [hour, minute];
}

async function openTab(
    page: Page,
    tab: 'classroom' | 'pedagogica-settings' | 'instructors' | 'students' | 'daily',
): Promise<void> {
    await page.locator(`.tab-classroom a[href="#${tab}"]`).click();
    await expect(page.locator(`#${tab}.tab-pane`)).toBeVisible();
}

/**
 * Responde 204 ao POST de gravação da turma e guarda o corpo: o navegador não sai da página (204 não navega), nada é
 * gravado e o teste lê exatamente o que o formulário enviou.
 */
async function captureSave(page: Page, pattern: RegExp): Promise<string[]> {
    const posts: string[] = [];
    await page.route(pattern, async (route: Route) => {
        if (route.request().method() !== 'POST') return route.fallback();
        posts.push(route.request().postData() ?? '');
        return route.fulfill({ status: 204 });
    });
    return posts;
}

/** A linha da lista com o texto do nome (a lista é um `CGridView`). */
function gridRow(page: Page, name: string): Locator {
    return page.locator('table.tag-table-primary tbody tr', {
        has: page.locator('td.link-update-grid-view a', { hasText: name }),
    });
}

/** Apaga a turma pela lista (aceita a confirmação). Devolve o corpo da resposta de exclusão. */
async function deleteFromList(page: Page, row: Locator): Promise<{ valid: boolean; message: string }> {
    const [response] = await Promise.all([
        page.waitForResponse(
            (r) =>
                /[?&]r=classroom(?:\/|%2F)default(?:\/|%2F)delete(&|$)/i.test(r.url()) &&
                r.request().method() === 'POST',
        ),
        acceptConfirm(page, () => row.locator('a.delete').click()),
    ]);
    expect(response.status(), 'status HTTP da exclusão').toBe(200);
    return (await response.json()) as { valid: boolean; message: string };
}

// Rede de segurança: se um teste do meio do ciclo falhar, a turma criada não pode ficar na lista (ela entraria no snapshot
// de classroom-list e no dado do banco de quem rodar de novo).
test.afterAll(async ({ browser }, testInfo: TestInfo) => {
    await removeLeftovers(browser, testInfo);
});

async function removeLeftovers(browser: Browser, testInfo: TestInfo): Promise<void> {
    const use = testInfo.project.use;
    const context = await browser.newContext({ baseURL: use.baseURL, storageState: use.storageState, locale: 'pt-BR' });
    try {
        const page = await context.newPage();
        await page.goto('/?r=classroom/default/index');
        const rows = page.locator('table.tag-table-primary tbody tr', {
            has: page.locator('td.link-update-grid-view a', { hasText: RUN.toUpperCase() }),
        });
        while ((await rows.count()) > 0) {
            const before = await rows.count();
            await deleteFromList(page, rows.first());
            await expect(rows).toHaveCount(before - 1);
        }
    } catch {
        // melhor esforço: o teste que falhou já tem o erro; a sobra, se houver, aparece na lista da próxima execução
    } finally {
        await context.close();
    }
}

test.describe('Turma: ciclo de criar, editar, componentes e excluir', () => {
    test.describe.configure({ mode: 'serial' });

    test('criar: campos obrigatórios, nome inválido, horários e salvar @smoke', async ({ page }) => {
        await routeStageOptions(page);
        await open(page, 'classroom/default/create');
        await ensureStageOptions(page, [STAGE_FIRST_YEAR]);

        // sem nada preenchido: o aviso agrega todos os obrigatórios em `.classroom-alert`, sem enviar o formulário
        await choose(page.locator('#Classroom_pedagogical_mediation_type'), '');
        await choose(page.locator('#Classroom_modality'), '');
        await page.locator('#Classroom_initial_time').fill('');
        await page.locator('#Classroom_final_time').fill('');
        for (const box of await page.locator('#Classroom_week_days input[type=checkbox]').all())
            await setChecked(box, false);
        for (const box of await page.locator('.js-assistance-types-container input[type=checkbox]').all())
            await setChecked(box, false);
        await page.locator('.save-classroom').click();
        const alert = page.locator('.classroom-alert');
        await expect(alert).toBeVisible();
        await expect(alert).toHaveClass(/alert-error/);
        for (const text of [
            'Nome é obrigatório',
            'Modalidade é obrigatório',
            'Etapa de Ensino é obrigatório',
            'Horário Inicial é obrigatório',
            'Horário Final é obrigatório',
            'Dias da semana é obrigatório',
            'Tipo de Mediação Didático-Pedagógica é obrigatório',
            'Tipos de Atendimento é obrigatório',
        ]) {
            await expect(alert, `aviso de obrigatório: ${text}`).toContainText(text);
        }
        await expect(page).toHaveURL(/[?&]r=classroom\/default\/create/);

        // nome com caractere fora da regra: mensagem no campo; nome certo: vira maiúsculo e a mensagem some
        const name = page.locator('#Classroom_name');
        await name.fill('ab#');
        await name.blur();
        await expect(page.locator('#Classroom_name_error')).toContainText('O campo aceita somente caracteres');
        await name.fill(NAME_TYPED);
        await name.blur();
        await expect(name).toHaveValue(NAME_SAVED);
        await expect(page.locator('#Classroom_name_error')).toHaveCount(0);

        // mediação presencial mostra o local de funcionamento (e passa a ser obrigatório)
        await expect(page.locator('#diff_location_container')).toBeHidden();
        await choose(page.locator('#Classroom_pedagogical_mediation_type'), '1');
        await expect(page.locator('#diff_location_container')).toBeVisible();
        await page.locator('.save-classroom').click();
        await expect(alert).toContainText('Local de Funcionamento Diferenciado');
        await choose(page.locator('#Classroom_diff_location'), '0');

        await choose(page.locator('#Classroom_modality'), '1');
        await chooseStage(page, STAGE_FIRST_YEAR.id);
        await page.locator('#Classroom_capacity').fill('2a5');
        await expect(page.locator('#Classroom_capacity')).toHaveValue('25');

        // o turno traz o horário da escola (o seed tem a manhã de 07:30 a 11:30); depois a pessoa digita os horários
        const initial = page.locator('#Classroom_initial_time');
        const final = page.locator('#Classroom_final_time');
        await Promise.all([
            page.waitForResponse(/[?&]r=classroom\/default\/updateTime/),
            choose(page.locator('#Classroom_turn'), 'M'),
        ]);
        await expect(initial).toHaveValue('07:30');
        await expect(final).toHaveValue('11:30');
        await typeTime(initial, '0812');
        await expect(initial).toHaveValue('08:12');
        expect(await hiddenTime(page, 'initial')).toEqual(['08', '10']);
        // horário final menor ou igual ao inicial é recusado
        await typeTime(final, '0800');
        await expect(page.locator('#Classroom_final_time_error')).toContainText('superior ao horário inicial');
        await typeTime(final, '1147');
        await expect(final).toHaveValue('11:47');
        await expect(page.locator('#Classroom_final_time_error')).toHaveCount(0);
        expect(await hiddenTime(page, 'final')).toEqual(['11', '45']);

        await setChecked(page.locator('#Classroom_week_days_monday'), true);
        await setChecked(page.locator('#Classroom_schooling'), true);

        await page.locator('.save-classroom').click();
        await page.waitForURL(/[?&]r=classroom\/default\/index/);
        await expect(page.locator('.alert-success').first()).toContainText(MSG_CREATED);

        const row = gridRow(page, NAME_SAVED);
        await expect(row).toHaveCount(1);
        await expect(row).toContainText('08:10 - 11:45');
        const href = (await row.locator('td.link-update-grid-view a').getAttribute('href')) ?? '';
        createdId = new URL(href, page.url()).searchParams.get('id') ?? '';
        expect(createdId, 'id da turma criada').toMatch(/^\d+$/);
    });

    test('editar: nome em maiúsculas, horários de 5 em 5, etapa (componentes e calendário) e tipo de atendimento @smoke', async ({
        page,
    }) => {
        expect(createdId, 'a turma criada pelo teste anterior').not.toBe('');
        const stagesRequested = await routeStageOptions(page);
        await open(page, 'classroom/default/update', { id: createdId });
        await ensureStageOptions(page, [STAGE_FIRST_YEAR, STAGE_SECOND_YEAR, STAGE_THIRD_YEAR]);
        // com `school_stages` no seed a turma abre com a etapa 14 já escolhida e o formulário pede os componentes ao carregar:
        // só interessam os pedidos feitos pelo teste
        stagesRequested.length = 0;

        // o que foi gravado volta preenchido
        await expect(page.locator('#Classroom_name')).toHaveValue(NAME_SAVED);
        await expect(page.locator('#Classroom_schooling')).toBeChecked();
        await expect(page.locator('#Classroom_week_days_monday')).toBeChecked();

        // nome: digitado em minúsculas, vira maiúsculo ao sair do campo
        const name = page.locator('#Classroom_name');
        await name.fill(NAME_EDITED_TYPED);
        await name.blur();
        await expect(name).toHaveValue(NAME_EDITED_SAVED);

        // horários: os minutos são arredondados para baixo, de 5 em 5 (09:23 -> 20 e 12:58 -> 55)
        await typeTime(page.locator('#Classroom_initial_time'), '0923');
        expect(await hiddenTime(page, 'initial')).toEqual(['09', '20']);
        await typeTime(page.locator('#Classroom_final_time'), '1258');
        expect(await hiddenTime(page, 'final')).toEqual(['12', '55']);

        await setChecked(page.locator('#Classroom_week_days_tuesday'), true);

        // etapa com matriz curricular (servidor de verdade): os componentes do diálogo vêm da matriz do 1º ano
        await chooseStage(page, STAGE_FIRST_YEAR.id);
        const disciplines = page.locator('#Disciplines option');
        expect(
            await disciplines.count(),
            'componentes da matriz do 1º ano (o seed tem Matemática e Ciências)',
        ).toBeGreaterThanOrEqual(2);

        // etapa sem matriz: a lista de componentes esvazia e o diálogo avisa
        await chooseStage(page, STAGE_SECOND_YEAR.id);
        await expect(disciplines).toHaveCount(0);
        await expect(page.locator('#Calendars option')).toHaveCount(0);
        await openTab(page, 'instructors');
        await page.locator('#newDiscipline').click();
        const dialog = page.locator('.ui-dialog', { has: page.locator('#teachingdata-dialog-form') });
        await expect(dialog).toBeVisible();
        await expect(page.locator('.no-curricular-matrix-error')).toBeVisible();
        await dialog.locator('.ui-dialog-buttonpane button').last().click();
        await expect(dialog).toBeHidden();

        // etapa com calendário: o select de calendário troca de lista
        await chooseStage(page, STAGE_THIRD_YEAR.id);
        await expect(page.locator('#Calendars option')).toHaveText(['Selecione um Calendário', CALENDAR_TITLE]);
        await expect(disciplines).toHaveCount(1);
        await choose(page.locator('#Calendars'), CALENDAR_ID);
        expect(stagesRequested, 'etapas pedidas ao servidor, na ordem').toEqual([
            STAGE_FIRST_YEAR.id,
            STAGE_SECOND_YEAR.id,
            STAGE_THIRD_YEAR.id,
        ]);

        // tipo de atendimento: AEE desmarca os outros; os outros desmarcam o AEE
        await openTab(page, 'classroom');
        const aee = page.locator('#Classroom_aee');
        const schooling = page.locator('#Classroom_schooling');
        const complementary = page.locator('#Classroom_complementary_activity');
        await setChecked(aee, true);
        await expect(aee).toBeChecked();
        await expect(schooling).not.toBeChecked();
        await expect(complementary).not.toBeChecked();
        await setChecked(schooling, true);
        await expect(schooling).toBeChecked();
        await expect(aee).not.toBeChecked();
        await setChecked(aee, true);
        await expect(schooling).not.toBeChecked();

        const stageBefore = (await gridRowStage(page, createdId)) ?? '';
        await page.locator('.save-classroom').click();
        await page.waitForURL(/[?&]r=classroom\/default\/index/);
        await expect(page.locator('.alert-success').first()).toContainText(MSG_UPDATED);
        createdName = NAME_EDITED_SAVED;

        const row = gridRow(page, createdName);
        await expect(row).toHaveCount(1);
        await expect(row).toContainText('09:20 - 12:55');
        expect(await row.locator('td').nth(3).innerText(), 'etapa da lista depois da troca').not.toBe(stageBefore);
    });

    test('componentes: sem professor e com o professor de seed, remover e o que vai no POST @smoke', async ({
        page,
    }) => {
        expect(createdId, 'a turma criada pelos testes anteriores').not.toBe('');
        await routeStageOptions(page);
        const saves = await captureSave(page, /[?&]r=classroom\/default\/update&id=\d+/);
        await open(page, 'classroom/default/update', { id: createdId });
        await ensureStageOptions(page, [STAGE_FIRST_YEAR]);
        await chooseStage(page, STAGE_FIRST_YEAR.id);

        const options = await page
            .locator('#Disciplines option')
            .evaluateAll((list) =>
                list.map((option) => ({
                    id: (option as HTMLOptionElement).value,
                    name: (option.textContent ?? '').trim(),
                })),
            );
        expect(options.length, 'componentes da etapa').toBeGreaterThanOrEqual(2);
        const [withoutInstructor, withInstructor] = options;

        await openTab(page, 'instructors');
        const dialog = page.locator('.ui-dialog', { has: page.locator('#teachingdata-dialog-form') });
        const create = dialog.locator('.ui-dialog-buttonpane button').first();

        // componente SEM professor: o diálogo aceita instrutor e cargo vazios
        await page.locator('#newDiscipline').click();
        await expect(dialog).toBeVisible();
        await expect(page.locator('.no-curricular-matrix-error')).toBeHidden();
        await choose(page.locator('#Disciplines'), [withoutInstructor.id]);
        await create.click();
        await expect(dialog).toBeHidden();
        const without = page.locator(`#DisciplinesWithoutInstructors li[discipline="${withoutInstructor.id}"]`);
        await expect(without).toHaveCount(1);
        await expect(without).toContainText(withoutInstructor.name);

        // instrutor sem cargo é recusado (o diálogo continua aberto e marca o campo)
        await page.locator('#newDiscipline').click();
        await expect(dialog).toBeVisible();
        await choose(page.locator('#Instructors'), INSTRUCTOR_ID);
        await choose(page.locator('#Disciplines'), [withInstructor.id]);
        await create.click();
        await expect(dialog).toBeVisible();
        await expect(page.locator('#Role_error')).toContainText('Selecione um cargo');

        // componente COM o professor de seed
        await choose(page.locator('#Role'), '1');
        await choose(page.locator('#ContractType'), '1');
        await create.click();
        await expect(dialog).toBeHidden();
        const withInstructorItem = page.locator(`#DisciplinesWithInstructors li[instructor="${INSTRUCTOR_ID}"]`);
        await expect(withInstructorItem).toHaveCount(1);
        await expect(withInstructorItem.locator(`li[discipline="${withInstructor.id}"]`)).toContainText(
            withInstructor.name,
        );

        // o POST leva os vínculos e o mapa de componentes (nada é gravado: o teste responde 204)
        await page.locator('.save-classroom').click();
        await expect.poll(() => saves.length, { message: 'POST de gravação da turma' }).toBe(1);
        const filled = new URLSearchParams(saves[0]);
        const teachingData = JSON.parse(filled.get('teachingData') ?? 'null') as Record<string, unknown>[];
        expect(teachingData).toHaveLength(1);
        expect(teachingData[0]).toMatchObject({
            Instructor: INSTRUCTOR_ID,
            Role: '1',
            ContractType: '1',
            RegentTeacher: 0,
        });
        expect(teachingData[0].Disciplines).toEqual([withInstructor.id]);
        const disciplinesMap = JSON.parse(filled.get('disciplines') ?? 'null') as Record<string, number>;
        expect(disciplinesMap[withoutInstructor.id], 'sem professor = 2').toBe(2);
        expect(disciplinesMap[withInstructor.id], 'com professor = 1').toBe(1);

        // remover os dois: as listas esvaziam
        await withInstructorItem.locator(`li[discipline="${withInstructor.id}"] a.deleteTeachingData`).click();
        await expect(page.locator('#DisciplinesWithInstructors li')).toHaveCount(0);
        await without.locator('a.deleteTeachingData').click();
        await expect(without).toHaveCount(0);

        await page.locator('.save-classroom').click();
        await expect.poll(() => saves.length, { message: 'segundo POST de gravação da turma' }).toBe(2);
        const emptied = new URLSearchParams(saves[1]);
        expect(JSON.parse(emptied.get('teachingData') ?? 'null')).toEqual([]);
        const emptiedMap = JSON.parse(emptied.get('disciplines') ?? 'null') as Record<string, number>;
        expect(emptiedMap[withoutInstructor.id], 'componente removido volta a 0').toBe(0);
        expect(emptiedMap[withInstructor.id], 'componente removido volta a 0').toBe(0);
    });

    test('excluir: a turma criada sai da lista com mensagem de sucesso @smoke', async ({ page }) => {
        expect(createdId, 'a turma criada pelos testes anteriores').not.toBe('');
        await open(page, 'classroom/default/index');
        const row = gridRow(page, createdName);
        await expect(row).toHaveCount(1);

        const result = await deleteFromList(page, row);
        expect(result).toEqual({ valid: true, message: MSG_DELETED });
        await expect(page.locator('.alert-success').first()).toContainText(MSG_DELETED);
        await expect(gridRow(page, RUN.toUpperCase())).toHaveCount(0);
    });
});

test.describe('Turma 9001 (seed): ordem diária, lotes e exclusão recusada', () => {
    test('ordem diária: arrastar, ordem alfabética e restaurar @smoke', async ({ page }) => {
        await open(page, 'classroom/default/update', { id: CLASSROOM_ID });
        await openTab(page, 'daily');
        const items = page.locator('#js-t-sortable li');
        const idsOf = (): Promise<string[]> => items.evaluateAll((list) => list.map((item) => item.id));
        const original = await idsOf();
        expect(original, 'a turma 9001 tem 5 matrículas no seed').toHaveLength(5);

        try {
            // arrastar o primeiro para o fim: a lista devolvida pelo servidor tem a ordem escolhida e posições 1..5
            const first = await items.first().boundingBox();
            const last = await items.last().boundingBox();
            expect(first && last, 'a lista da ordem diária está visível').toBeTruthy();
            if (!first || !last) return;
            const x = first.x + first.width / 2;
            await page.mouse.move(x, first.y + first.height / 2);
            await page.mouse.down();
            await page.mouse.move(x, first.y + first.height / 2 + 6, { steps: 3 });
            await page.mouse.move(x, last.y + last.height + 6, { steps: 15 });
            const [dragged] = await Promise.all([
                page.waitForResponse((response) => /[?&]r=classroom\/default\/changeenrollments/i.test(response.url())),
                page.mouse.up(),
            ]);
            expect(dragged.status(), 'status HTTP da reordenação').toBe(200);
            const draggedList = JSON.parse(await dragged.text()) as { id: number; name: string; daily_order: number }[];
            const expectedAfterDrag = [...original.slice(1), original[0]];
            expect(draggedList.map((item) => String(item.id))).toEqual(expectedAfterDrag);
            expect(draggedList.map((item) => item.daily_order)).toEqual([1, 2, 3, 4, 5]);
            await expect.poll(idsOf, { message: 'a lista na tela segue a resposta' }).toEqual(expectedAfterDrag);

            // a ordem foi gravada: ao recarregar a lista vem na mesma ordem
            await open(page, 'classroom/default/update', { id: CLASSROOM_ID });
            await openTab(page, 'daily');
            expect(await idsOf()).toEqual(expectedAfterDrag);

            // ordem alfabética: posições distintas, nomes em ordem do português do Brasil (acento e caixa não contam)
            const [alphabetic] = await Promise.all([
                page.waitForResponse((response) => /[?&]r=classroom\/default\/updateDailyOrder/.test(response.url())),
                page.locator('#js-alphabetic-order').click(),
            ]);
            expect(alphabetic.status(), 'status HTTP da ordem alfabética').toBe(200);
            const sorted = JSON.parse(await alphabetic.text()) as { id: number; name: string; daily_order: number }[];
            expect(sorted).toHaveLength(5);
            expect(sorted.map((item) => item.daily_order)).toEqual([1, 2, 3, 4, 5]);
            const collator = new Intl.Collator('pt-BR', { sensitivity: 'base' });
            for (let index = 1; index < sorted.length; index += 1) {
                expect(
                    collator.compare(sorted[index - 1].name, sorted[index].name),
                    `${sorted[index - 1].name} antes de ${sorted[index].name}`,
                ).toBeLessThanOrEqual(0);
            }
            await expect
                .poll(idsOf, { message: 'a lista na tela segue a ordem alfabética' })
                .toEqual(sorted.map((item) => String(item.id)));
            await expect(items.first()).toContainText(sorted[0].name);
        } finally {
            await restoreOrder(page, original);
        }
    });

    for (const batch of [
        { route: 'classroom/default/batchupdatenrollment', title: 'rematrícula', fields: ['reenrollment'] },
        { route: 'classroom/default/batchupdatetransport', title: 'transporte', fields: ['public_transport'] },
        {
            route: 'classroom/default/batchupdatetotal',
            title: 'etapa e situação',
            fields: ['edcenso_stage_vs_modality_fk', 'status'],
        },
    ]) {
        test(`lote (${batch.title}): reenvia os valores de hoje com o token do formulário @smoke`, async ({ page }) => {
            await open(page, batch.route, { id: CLASSROOM_ID });
            const form = page.locator('form#classroom-form');
            const selects = form.locator('#StudentsList tbody select');
            expect(await selects.count(), 'um select por matrícula e campo').toBe(5 * batch.fields.length);

            const read = (): Promise<Record<string, string>> =>
                selects.evaluateAll((list) =>
                    Object.fromEntries(
                        list.map((select) => [(select as HTMLSelectElement).name, (select as HTMLSelectElement).value]),
                    ),
                );
            const before = await read();
            for (const field of batch.fields) {
                for (let index = 0; index < 5; index += 1) {
                    expect(Object.keys(before), 'campo de cada matrícula').toContain(
                        `${ids.enrollmentId + index}[${field}]`,
                    );
                }
            }

            // o token do CSRF vai no formulário, como o navegador o envia
            const token = await form.locator('input[name="YII_CSRF_TOKEN"]').inputValue();
            expect(token, 'token do CSRF no formulário').not.toBe('');

            const [request, response] = await Promise.all([
                page.waitForRequest((r) => r.method() === 'POST' && r.url().includes(batch.route)),
                page.waitForResponse((r) => r.request().method() === 'POST' && r.url().includes(batch.route)),
                form.locator('input[type="submit"]').click(),
            ]);
            const body = new URLSearchParams(request.postData() ?? '');
            expect(body.get('YII_CSRF_TOKEN'), 'o POST leva o token').toBe(token);
            for (const [name, value] of Object.entries(before))
                expect(body.get(name), `valor enviado de ${name}`).toBe(value);
            expect(response.status(), 'a mesma tela, sem erro').toBe(200);

            await page.waitForLoadState('networkidle');
            await expect(page.locator('#StudentsList')).toBeVisible();
            await expect(form.locator('.errorSummary')).toHaveCount(0);
            expect(await read(), 'os valores seguem iguais depois do envio').toEqual(before);
        });
    }

    test('excluir a turma 9001 (tem matrícula): a lista mostra a recusa e a turma continua @smoke', async ({
        page,
    }) => {
        await open(page, 'classroom/default/index');
        const row = page.locator('table.tag-table-primary tbody tr', {
            has: page.getByRole('cell', { name: CLASSROOM_ID, exact: true }),
        });
        await expect(row).toHaveCount(1);

        const result = await deleteFromList(page, row);
        expect(result).toEqual({ valid: false, message: MSG_HAS_ENROLLMENTS });
        await expect(page.locator('.alert-error').first()).toContainText(MSG_HAS_ENROLLMENTS);
        await expect(page.locator('.alert-success')).toHaveCount(0);

        await open(page, 'classroom/default/index');
        await expect(row).toHaveCount(1);
    });
});

/**
 * Volta a ordem diária da 9001 ao que a tela mostrava no começo (movendo os itens no DOM e avisando a lista, o que o
 * arrastar faz) e confere a resposta do servidor. Não dá para devolver `daily_order` a NULL pela tela: o que fica gravado
 * é 1..5 na ordem original.
 */
async function restoreOrder(page: Page, original: string[]): Promise<void> {
    await open(page, 'classroom/default/update', { id: CLASSROOM_ID });
    await openTab(page, 'daily');
    const list = page.locator('#js-t-sortable');
    const [restored] = await Promise.all([
        page.waitForResponse((response) => /[?&]r=classroom\/default\/changeenrollments/i.test(response.url())),
        list.evaluate((ul, order) => {
            for (const id of order) {
                const item = document.getElementById(id);
                if (item) ul.appendChild(item);
            }
            ul.dispatchEvent(new Event('sortupdate', { bubbles: true }));
        }, original),
    ]);
    const result = JSON.parse(await restored.text()) as { id: number }[];
    expect(
        result.map((item) => String(item.id)),
        'ordem restaurada',
    ).toEqual(original);
}

/** Texto da coluna "Etapa" da linha da turma na lista (abre a lista numa aba própria para não perder o formulário). */
async function gridRowStage(page: Page, classroomId: string): Promise<string | null> {
    const list = await page.context().newPage();
    try {
        await list.goto('/?r=classroom/default/index');
        const row = list.locator('table.tag-table-primary tbody tr', {
            has: list.locator(`a[href$="id=${classroomId}"]`),
        });
        return (await row.count()) > 0 ? await row.locator('td').nth(3).innerText() : null;
    } finally {
        await list.close();
    }
}
