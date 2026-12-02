import type { Locator, Page } from '@playwright/test';
import fs from 'node:fs';
import { test, expect } from '../support/guard';

// R4-GRADES-01: fluxos das telas de lançamento de notas (gradesRelease) e de boletim (reportCard), nas duas rotas
// (`grades/default/*` e `grades/entry/*`). O smoke e o visual da tela vazia estão em grades.spec.ts.
//
// O spec foi escrito contra o JS antigo (app/modules/grades/resources/legacy/* e js/enrollment/gradesRelease) e passa
// igual contra o novo (frontend/pages/grades): só depende de ids, classes `js-grades-*` e do que a tela mostra, nunca de
// como o JS foi escrito.
//
// A turma e as disciplinas vêm do servidor de verdade (seed: turma 9001, "1º Ano A", Ciências e Matemática). As notas, a
// regra e as unidades vêm de JSON fixo no formato dos controllers (DefaultController::actionGetGradesRelease e
// actionGetReportCardGrades): o seed não traz estrutura de notas. Os salvamentos também são simulados, para o teste não
// gravar nada no banco; o que se confere é o que o JS envia.

/**
 * Forma canônica de um trecho de HTML: uma linha por nó, com os atributos em ordem alfabética e o texto sem espaços
 * sobrando. A ordem dos atributos e o recuo mudam com o sanitizador, mas não mudam a tela.
 */
async function canonicalHtml(page: Page, html: string): Promise<string[]> {
  return page.evaluate((markup) => {
    const out: string[] = [];
    const walk = (node: Node, depth: number) => {
      if (node.nodeType === Node.TEXT_NODE) {
        const text = (node.textContent ?? '').replace(/\s+/g, ' ').trim();
        if (text) out.push(`${' '.repeat(depth)}#${text}`);
        return;
      }
      if (!(node instanceof Element)) return;
      const attrs = Array.from(node.attributes)
        // `cursor` sozinho no style vem do `ajaxComplete` da ponte (todo `a` ganha `cursor: pointer` depois de um $.ajax);
        // o `core/http` usa fetch, que não dispara esse evento, e um `a` com href já tem o cursor de mão.
        .filter((attr) => !(attr.name === 'style' && /^cursor:\s*pointer;?$/.test(attr.value.trim())))
        .map((attr) => `${attr.name}=${JSON.stringify(attr.value)}`)
        .sort()
        .join(' ');
      out.push(`${' '.repeat(depth)}<${node.tagName.toLowerCase()}${attrs ? ` ${attrs}` : ''}>`);
      node.childNodes.forEach((child) => walk(child, depth + 1));
    };
    const root = new DOMParser().parseFromString(`<body>${markup}</body>`, 'text/html').body;
    walk(root, 0);
    return out;
  }, html);
}

/**
 * Compara a tabela montada com o snapshot gravado contra o JS antigo (o oráculo). A única diferença permitida é o
 * endereço da ficha individual, que agora vem da rota gerada (`/?r=schoolreport/forms/individualRecord`).
 */
async function expectLegacyTable(page: Page, snapshotName: string): Promise<void> {
  const actual = await page.locator('.js-grades-container').innerHTML();
  const legacy = fs
    .readFileSync(test.info().snapshotPath(snapshotName), 'utf8')
    .replaceAll('href="?r=schoolreport/forms/IndividualRecord&', 'href="/?r=schoolreport/forms/individualRecord&')
    .replaceAll('href="?r=schoolreport/forms/IndividualRecord&amp;', 'href="/?r=schoolreport/forms/individualRecord&amp;');
  expect(await canonicalHtml(page, actual)).toEqual(await canonicalHtml(page, legacy));
}

const CLASSROOM_ID = '9001';
const DISCIPLINE_ID = '3';

type Kind = 'release' | 'report';

interface PageCase {
  id: string;
  kind: Kind;
  route: string;
  /** Rota que a página usa para listar as disciplinas (a de reportCard na rota `entry` ainda é a `default`). */
  disciplinesRoute: string;
  loadRoute: string;
  saveRoute: string;
}

const RELEASE_LOAD = 'grades/default/getGradesRelease';
const RELEASE_SAVE = 'grades/default/saveGradesRelease';
const REPORT_LOAD = 'grades/default/getReportCardGrades';
const REPORT_SAVE = 'grades/default/saveGradesReportCard';

const PAGES: PageCase[] = [
  { id: 'release-default', kind: 'release', route: 'grades/default/gradesRelease', disciplinesRoute: 'grades/default/getDisciplines', loadRoute: RELEASE_LOAD, saveRoute: RELEASE_SAVE },
  { id: 'release-entry', kind: 'release', route: 'grades/entry/gradesRelease', disciplinesRoute: 'grades/entry/getDisciplines', loadRoute: RELEASE_LOAD, saveRoute: RELEASE_SAVE },
  { id: 'report-default', kind: 'report', route: 'grades/default/reportCard', disciplinesRoute: 'grades/default/getDisciplines', loadRoute: REPORT_LOAD, saveRoute: REPORT_SAVE },
  { id: 'report-entry', kind: 'report', route: 'grades/entry/reportCard', disciplinesRoute: 'grades/default/getDisciplines', loadRoute: REPORT_LOAD, saveRoute: REPORT_SAVE },
];

// ---------------------------------------------------------------------------------------------------------------------
// Dados fixos (formato dos controllers)
// ---------------------------------------------------------------------------------------------------------------------

interface GradeCell {
  value: string | null;
  concept: string | null;
  faults: string | null;
  givenClasses: string | null;
}

const cell = (value: string | null, faults: string | null, givenClasses: string | null, concept: string | null = null): GradeCell => ({
  value,
  concept,
  faults,
  givenClasses,
});

interface StudentRow {
  enrollmentId: number;
  daily_order: string | null;
  studentName: string;
  grades: GradeCell[];
  faults: never[];
  finalMedia: string;
  recFinal: string;
  finalConcept: string | null;
  situation: string;
}

function student(id: number, name: string, grades: GradeCell[], extra: Partial<StudentRow> = {}): StudentRow {
  return { enrollmentId: id, daily_order: null, studentName: name, grades, faults: [], finalMedia: '', recFinal: '', finalConcept: null, situation: '', ...extra };
}

const UNITIES = [
  { id: '1', name: '1ª Unidade', type: 'U' },
  { id: '2', name: '2ª Unidade', type: 'U' },
];
const CONCEPTS = { 1: 'A', 2: 'B', 3: 'C' };

/** Regra de notas, com recuperação final, duas unidades. Dois alunos têm aulas dadas e faltas. */
const RELEASE_N = {
  valid: true,
  rule: 'N',
  hasRecovery: 1,
  concepts: CONCEPTS,
  unities: UNITIES,
  students: [
    student(9003, 'Hélio Nogueira', [cell('7.5', '2', '20'), cell('8', '3', '10')], { finalMedia: '7.8', recFinal: '9', situation: 'Aprovado' }),
    student(9004, "Isadora D'Ávila & Filhos", [cell(null, null, null), cell('', '1', null)], { daily_order: '5', finalMedia: '', recFinal: '', situation: 'Cursando' }),
    student(9005, '  Kléber Pereira  ', [cell('10', '0', '20'), cell('6.25', null, '10')], { finalMedia: '8.1', recFinal: '', situation: 'Aprovado' }),
  ],
};

/** Regra de notas sem recuperação final. */
const RELEASE_N_NO_RECOVERY = { ...RELEASE_N, hasRecovery: 0 };

/** Regra de conceitos. */
const RELEASE_C = {
  valid: true,
  rule: 'C',
  hasRecovery: 0,
  concepts: CONCEPTS,
  unities: UNITIES,
  students: [
    student(9003, 'Hélio Nogueira', [cell(null, '1', '20', '2'), cell(null, '0', '10', '3')], { finalConcept: '2', situation: 'Aprovado' }),
    student(9004, 'Isadora Moreira', [cell(null, null, null, null), cell(null, null, null, '1')], { finalConcept: null, situation: '' }),
  ],
};

/** Ninguém tem aulas dadas: o cálculo da frequência não roda e a tela repete o último valor (defeito mantido). */
const RELEASE_NO_GIVEN_CLASSES = {
  ...RELEASE_N_NO_RECOVERY,
  students: [student(9003, 'Hélio Nogueira', [cell('5', '1', null), cell('5', '1', null)]), student(9004, 'Isadora Moreira', [cell(null, null, null), cell(null, null, null)])],
};

const REPORT_N = {
  valid: true,
  rule: 'N',
  unities: UNITIES,
  students: [
    student(9003, 'Hélio Nogueira', [cell('7.5', '2', '20'), cell('8', '3', '20'), cell('9.04', '1', '20')], { finalMedia: '8.1' }),
    student(9004, "Isadora D'Ávila & Filhos", [cell(null, null, null), cell('', '1', null), cell('4', '0', null)], { daily_order: '5', finalMedia: '' }),
  ],
};

const REPORT_C = {
  valid: true,
  rule: 'C',
  concepts: CONCEPTS,
  unities: UNITIES,
  students: [
    student(9003, 'Hélio Nogueira', [cell(null, '1', '20', '2'), cell(null, '0', '20', '3'), cell(null, '0', '20', '1')], { finalConcept: '2', situation: 'Aprovado' }),
    student(9004, 'Isadora Moreira', [cell(null, null, null, null), cell(null, null, null, null), cell(null, null, null, null)], { situation: '' }),
  ],
};

/** O servidor responde com `valid: false` e uma mensagem (turma sem alunos, por exemplo). */
const NOT_VALID = { valid: false, message: 'Não há estudantes matriculados na turma.' };

// ---------------------------------------------------------------------------------------------------------------------
// Ajudantes
// ---------------------------------------------------------------------------------------------------------------------

interface Captured {
  route: string;
  method: string;
  /** Corpo urlencoded decodificado, na ordem em que foi enviado. */
  body: Array<[string, string]>;
}

/** Registra as chamadas `?r=grades/...` da página (rota e corpo). */
function captureRequests(page: Page): Captured[] {
  const calls: Captured[] = [];
  page.on('request', (request) => {
    const url = new URL(request.url());
    const route = url.searchParams.get('r') ?? '';
    if (!route.startsWith('grades/') || request.method() !== 'POST') return;
    const body = [...new URLSearchParams(request.postData() ?? '').entries()];
    calls.push({ route, method: request.method(), body });
  });
  return calls;
}

/** Responde a uma rota do módulo com um corpo fixo (`text/html`, como o `echo` do controller; o erro vai como JSON). */
async function mock(page: Page, route: string, reply: { status?: number; body: unknown; json?: boolean }): Promise<void> {
  const pattern = new RegExp(`[?&]r=${route.replace(/\//g, '\\/')}(&|$)`);
  await page.route(pattern, (request) =>
    request.fulfill({
      status: reply.status ?? 200,
      contentType: reply.json ? 'application/json; charset=UTF-8' : 'text/html; charset=UTF-8',
      body: typeof reply.body === 'string' ? reply.body : JSON.stringify(reply.body),
    }),
  );
}

async function openPage(page: Page, route: string): Promise<void> {
  const response = await page.goto(`/?r=${route}`);
  expect(response?.status(), `status HTTP de ${route}`).toBeLessThan(400);
  await page.waitForLoadState('networkidle');
}

/** O select2 3 esconde o `<select>` original; `force` pula a checagem de visibilidade e ainda dispara `change`. */
async function choose(select: Locator, value: string): Promise<void> {
  await select.selectOption(value, { force: true });
}

/** Escolhe a turma e espera a lista de disciplinas do servidor. */
async function pickClassroom(page: Page): Promise<void> {
  await choose(page.locator('select#classroom'), CLASSROOM_ID);
  await expect(page.locator('select#discipline option')).toHaveCount(3);
}

/** Escolhe a disciplina e espera a tabela (ou a mensagem) aparecer. */
async function pickDiscipline(page: Page, value = DISCIPLINE_ID): Promise<void> {
  await choose(page.locator('select#discipline'), value);
}

async function loadTable(page: Page, loadRoute: string, body: unknown): Promise<void> {
  await mock(page, loadRoute, { body });
  await pickClassroom(page);
  await pickDiscipline(page);
  await expect(page.locator('.js-grades-container .grades-table')).toBeVisible();
  await expect(page.locator('.js-grades-loading')).toBeHidden();
}

/** Texto das células de uma linha, sem os espaços da indentação do template. */
async function rowTexts(row: Locator): Promise<string[]> {
  return (await row.locator('td').allInnerTexts()).map((text) => text.replace(/\s+/g, ' ').trim());
}

/** Corpo de um POST como objeto achatado (`students[0][grades][0][value]` → chave igual), para comparar por igualdade. */
function asObject(call: Captured): Record<string, string> {
  return Object.fromEntries(call.body);
}

/** A última `td.final-media` de cada linha é a da frequência (a ordem e a média final vêm antes). */
async function lastFinalMediaCells(page: Page): Promise<string[]> {
  return page.locator('.grades-table tbody tr').evaluateAll((rows) =>
    rows.map((row) => {
      const cells = row.querySelectorAll('td.final-media');
      return cells[cells.length - 1]?.textContent?.trim() ?? '';
    }),
  );
}

async function typeInto(input: Locator, text: string): Promise<void> {
  await input.click();
  await input.pressSequentially(text);
}

// ---------------------------------------------------------------------------------------------------------------------
// Testes
// ---------------------------------------------------------------------------------------------------------------------

for (const pageCase of PAGES) {
  test.describe(`grades ${pageCase.id}`, () => {
    test(`carrega disciplinas e a tabela, com as rotas e o corpo esperados @smoke`, async ({ page }) => {
      const calls = captureRequests(page);
      await openPage(page, pageCase.route);

      // estado inicial: só os dois selects; contêiner, botão e mensagem escondidos
      await expect(page.locator('#grades-save-button')).toBeHidden();
      await expect(page.locator('.js-grades-loading')).toBeHidden();

      await pickClassroom(page);
      expect(await page.locator('select#discipline option').allInnerTexts()).toEqual(['Selecione...', 'Ciências', 'Matemática']);
      expect(calls.map((c) => [c.route, c.body])).toEqual([[pageCase.disciplinesRoute, [['classroom', CLASSROOM_ID]]]]);

      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await mock(page, pageCase.loadRoute, { body });
      await pickDiscipline(page);
      await expect(page.locator('.js-grades-container .grades-table')).toBeVisible();

      expect(calls.map((c) => [c.route, c.body]).slice(1)).toEqual([[pageCase.loadRoute, [['classroom', CLASSROOM_ID], ['discipline', DISCIPLINE_ID]]]]);
      await expect(page.locator('#grades-save-button')).toBeVisible();
      await expect(page.locator('.js-grades-alert')).toBeHidden();
      await expect(page.locator('.js-grades-loading')).toBeHidden();
      await expect(page.locator('.js-grades-container')).toHaveCSS('opacity', '1');
      await expect(page.locator('.js-grades-container')).toHaveCSS('pointer-events', 'auto');

      const rows = page.locator('.grades-table tbody tr');
      await expect(rows).toHaveCount(body.students.length);
      await expect(page.locator('.grades-table')).toHaveAttribute('concept', 'N');

      if (pageCase.kind === 'release') {
        // Aulas dadas por unidade, preenchidas com o primeiro aluno que tem valor
        await expect(page.locator('input.givenClasses0')).toHaveValue('20');
        await expect(page.locator('input.givenClasses1')).toHaveValue('10');
        await expect(page.locator('.grades-table thead')).toContainText('Recuperação Final');
        expect(await rowTexts(rows.nth(0))).toEqual(['1', 'Hélio Nogueira', '', '', '', '', '', '7.8', '83%', 'Aprovado']);
        // daily_order tem prioridade sobre o índice; nome com & e aspas; espaços aparados
        expect((await rowTexts(rows.nth(1)))[0]).toBe('5');
        expect((await rowTexts(rows.nth(1)))[1]).toBe("Isadora D'Ávila & Filhos");
        expect((await rowTexts(rows.nth(2)))[1]).toBe('Kléber Pereira');
        await expect(rows.nth(0).locator('input.grade').nth(0)).toHaveValue('7.5');
        await expect(rows.nth(2).locator('input.grade').nth(1)).toHaveValue('6.3');
        await expect(rows.nth(0).locator('input.rec-final')).toHaveValue('9');
      } else {
        await expect(page.locator('input.givenClasses0')).toHaveValue('20');
        await expect(page.locator('input.givenClasses2')).toHaveValue('20');
        expect(await page.locator('.grades-table thead tr').nth(1).innerText()).toContain('Ficha individual');
        const link = rows.nth(0).locator('a.t-link-button--info');
        await expect(link).toHaveAttribute('href', '/?r=schoolreport/forms/individualRecord&enrollment_id=9003');
        await expect(link).toHaveAttribute('target', '_blank');
        await expect(rows.nth(0).locator('input.grade').nth(2)).toHaveValue('9.0');
        expect((await rowTexts(rows.nth(0))).slice(-1)).toEqual(['8.1']);
        expect((await rowTexts(rows.nth(1)))[2]).toBe("Isadora D'Ávila & Filhos");
      }
    });

    test('a tabela montada é a mesma nas duas rotas (HTML idêntico ao snapshot) @smoke', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await expectLegacyTable(page, `grades-${pageCase.kind}-table-notes.html`);
    });

    test('regra de conceitos: selects com o conceito marcado e o conceito final @smoke', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_C : REPORT_C;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);

      await expect(page.locator('.grades-table')).toHaveAttribute('concept', 'C');
      const first = page.locator('.grades-table tbody tr').first();
      const selects = first.locator('select.grade-concept:not(.final-concept)');
      await expect(selects.first()).toHaveValue('2');
      await expect(selects.nth(1)).toHaveValue('3');
      await expect(first.locator('select.final-concept')).toHaveValue('2');
      // opção vazia + os três conceitos
      expect((await first.locator('select.final-concept option').allInnerTexts()).map((text) => text.trim())).toEqual(['', 'A', 'B', 'C']);
      await expect(page.locator('.grades-table thead')).toContainText('Conceito Final');

      await expectLegacyTable(page, `grades-${pageCase.kind}-table-concepts.html`);
    });

    test('filtros de digitação: faltas só numéricas e nota no formato permitido @smoke', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);

      const row = page.locator('.grades-table tbody tr').nth(1);
      const faults = row.locator('input.faults').first();
      await faults.fill('');
      await typeInto(faults, '12');
      await expect(faults).toHaveValue('12');
      await typeInto(faults, 'a');
      // um caractere inválido limpa o campo inteiro (comportamento do legado)
      await expect(faults).toHaveValue('');

      const grade = row.locator('input.grade').first();
      await grade.fill('');
      await typeInto(grade, '8.5');
      await expect(grade).toHaveValue('8.5');
      await grade.fill('');
      await typeInto(grade, '8.55');
      await expect(grade).toHaveValue('');
      await grade.fill('');
      await typeInto(grade, '8,5');
      // "," não é numérico para o jQuery.isNumeric: limpa o campo, e o "5" digitado depois recomeça o valor
      await expect(grade).toHaveValue('5');

      if (pageCase.kind === 'release') {
        // gradesRelease aceita qualquer inteiro; reportCard limita a 10 (abaixo)
        await grade.fill('');
        await typeInto(grade, '12');
        await expect(grade).toHaveValue('12');
        const rec = row.locator('input.rec-final');
        if ((await rec.count()) > 0) {
          await rec.fill('');
          await typeInto(rec, '7.5');
          await expect(rec).toHaveValue('7.5');
          await typeInto(rec, 'x');
          await expect(rec).toHaveValue('');
        }
      } else {
        await grade.fill('');
        await typeInto(grade, '10');
        await expect(grade).toHaveValue('10');
        await grade.fill('');
        await typeInto(grade, '11');
        await expect(grade).toHaveValue('');
        await grade.fill('');
        await typeInto(grade, '10.5');
        // passa na expressão, mas é maior que 10: vira 10
        await expect(grade).toHaveValue('10');
      }
    });

    test('salvar: corpo enviado e, com sucesso, mensagem e recarga da tabela @smoke', async ({ page }) => {
      const calls = captureRequests(page);
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await mock(page, pageCase.saveRoute, { body: { valid: true } });

      const row = page.locator('.grades-table tbody tr').nth(1);
      await row.locator('input.grade').first().fill('6.5');
      await row.locator('input.faults').first().fill('4');
      calls.length = 0;
      await page.locator('#save').click();

      await expect(page.locator('.js-grades-alert.alert-success')).toHaveText('Notas registradas com sucesso!');
      await expect(page.locator('.js-grades-alert')).toBeVisible();
      await expect(page.locator('.js-grades-loading')).toBeHidden();
      await expect(page.locator('.js-grades-container')).toHaveCSS('opacity', '1');

      // 1º: o salvamento; 2º: a recarga da tabela (o `change` do select de disciplina)
      expect(calls.map((c) => c.route)).toEqual([pageCase.saveRoute, pageCase.loadRoute]);
      const saved = asObject(calls[0]);
      // `undefined` = a chave não vai no corpo (o `$.ajax` do jQuery descarta valor `undefined`: ver o Handoff do card)
      const expected: Record<string, string | undefined> = {
        classroom: CLASSROOM_ID,
        discipline: DISCIPLINE_ID,
        rule: 'N',
        'students[0][enrollmentId]': '9003',
        'students[0][grades][0][value]': '7.5',
        'students[0][grades][0][faults]': '2',
        'students[0][grades][0][givenClasses]': '20',
        'students[0][grades][1][value]': '8.0',
        'students[0][grades][1][faults]': '3',
        'students[1][enrollmentId]': '9004',
        'students[1][grades][0][value]': '6.5',
        'students[1][grades][0][faults]': '4',
        'students[1][grades][0][givenClasses]': '20',
        'students[1][grades][1][value]': '',
        'students[1][grades][1][faults]': '1',
      };
      if (pageCase.kind === 'release') {
        expected['students[0][grades][1][givenClasses]'] = '10';
        expected['students[1][grades][1][givenClasses]'] = '10';
        expected['students[0][recFinal]'] = '9';
        expected['students[0][finalConcept]'] = undefined;
        expected['students[1][recFinal]'] = '';
        expected['students[1][finalConcept]'] = undefined;
        expected['students[2][recFinal]'] = '';
        expected['students[2][finalConcept]'] = undefined;
      } else {
        expected['students[0][finalConcept]'] = undefined;
        expected['students[1][finalConcept]'] = undefined;
        // reportCard: 3 trimestres, sempre
        expected['students[0][grades][2][value]'] = '9.0';
        expected['students[0][grades][2][faults]'] = '1';
        expected['students[0][grades][2][givenClasses]'] = '20';
        expected['students[1][grades][2][value]'] = '4.0';
        expected['students[1][grades][2][faults]'] = '0';
        expected['students[1][grades][2][givenClasses]'] = '20';
        expected['students[0][grades][1][givenClasses]'] = '20';
        expected['students[1][grades][1][givenClasses]'] = '20';
      }
      // Só as chaves do aluno 0 e 1 (o 2 existe só em gradesRelease): compara o que é comum e as chaves do aluno extra
      for (const [key, value] of Object.entries(expected)) {
        if (value === undefined) expect(key in saved, `${key} não deve ir no corpo`).toBe(false);
        else expect(saved[key], key).toBe(value);
      }
      expect(Object.keys(saved).filter((key) => key.startsWith('students[0]')).length).toBeGreaterThan(0);
    });

    test('salvar com conceitos envia o conceito escolhido e o conceito final @smoke', async ({ page }) => {
      const calls = captureRequests(page);
      const body = pageCase.kind === 'release' ? RELEASE_C : REPORT_C;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await mock(page, pageCase.saveRoute, { body: { valid: true } });

      const row = page.locator('.grades-table tbody tr').nth(1);
      await choose(row.locator('select.grade-concept:not(.final-concept)').first(), '3');
      await choose(row.locator('select.final-concept'), '1');
      calls.length = 0;
      await page.locator('#save').click();
      await expect(page.locator('.js-grades-alert.alert-success')).toBeVisible();

      const saved = asObject(calls[0]);
      expect(saved.rule).toBe('C');
      expect(saved['students[1][enrollmentId]']).toBe('9004');
      expect(saved['students[1][grades][0][value]']).toBe('3');
      // o conceito da 2ª unidade do aluno 2 vem do servidor: 1 em gradesRelease, nenhum em reportCard
      expect(saved['students[1][grades][1][value]']).toBe(pageCase.kind === 'release' ? '1' : '');
      expect(saved['students[1][finalConcept]']).toBe('1');
      expect(saved['students[0][grades][0][value]']).toBe('2');
      expect(saved['students[0][finalConcept]']).toBe('2');
      // Defeito mantido: o select do conceito final também tem a classe `grade-concept`, então entra como mais uma "nota"
      // da lista (sem faltas nem aulas dadas: a célula seguinte não tem campo, o valor é `undefined` e o `$.ajax` descarta a chave).
      const extra = pageCase.kind === 'release' ? 2 : 3;
      expect(saved[`students[1][grades][${extra}][value]`]).toBe('1');
      expect(`students[1][grades][${extra}][faults]` in saved).toBe(false);
      expect(`students[1][grades][${extra}][givenClasses]` in saved).toBe(false);
    });

    test('resposta com valid=false mostra a mensagem do servidor @smoke', async ({ page }) => {
      await openPage(page, pageCase.route);
      await mock(page, pageCase.loadRoute, { body: NOT_VALID });
      await pickClassroom(page);
      await pickDiscipline(page);
      const alert = page.locator('.js-grades-alert');
      await expect(alert).toHaveText('Não há estudantes matriculados na turma.');
      await expect(alert).toHaveClass(/alert-error/);
      await expect(alert).not.toHaveClass(/alert-success/);
      await expect(alert).toBeVisible();
      await expect(page.locator('.js-grades-loading')).toBeHidden();
      await expect(page.locator('.js-grades-container')).toHaveCSS('opacity', '1');
    });

    test('limpar a turma ou a disciplina esconde a tabela, o botão e a mensagem @smoke', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await choose(page.locator('select#discipline'), '');
      await expect(page.locator('.js-grades-container')).toBeHidden();
      await expect(page.locator('.js-grades-alert')).toBeHidden();

      await pickDiscipline(page);
      await expect(page.locator('.js-grades-container')).toBeVisible();
      await choose(page.locator('select#classroom'), '');
      await expect(page.locator('.js-grades-container')).toBeHidden();
    });

    test('lista de disciplinas vazia vira uma opção sem texto (valor -1) e pede a tabela com -1 @smoke', async ({ page }) => {
      const calls = captureRequests(page);
      await openPage(page, pageCase.route);
      await mock(page, pageCase.disciplinesRoute, { body: '' });
      await mock(page, pageCase.loadRoute, { body: NOT_VALID });
      await choose(page.locator('select#classroom'), CLASSROOM_ID);
      await expect(page.locator('select#discipline option')).toHaveCount(1);
      await expect(page.locator('select#discipline option')).toHaveAttribute('value', '-1');
      await expect(page.locator('.js-grades-alert')).toHaveText('Não há estudantes matriculados na turma.');
      expect(calls.map((c) => [c.route, c.body])).toEqual([
        [pageCase.disciplinesRoute, [['classroom', CLASSROOM_ID]]],
        [pageCase.loadRoute, [['classroom', CLASSROOM_ID], ['discipline', '-1']]],
      ]);
    });

    test('as opções de disciplina chegam com entidades e são sanitizadas (nenhum script roda) @smoke', async ({ page }) => {
      await openPage(page, pageCase.route);
      // como o controller: o primeiro <option> sai cru; os demais, com htmlspecialchars
      const encoded = (markup: string): string => markup.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
      const options = ['<option value="7">Arte &amp; Cultura</option>', '<option value="8" onclick="window.__xss = 1">Hack</option>'].join('');
      await mock(page, pageCase.disciplinesRoute, { body: `<option value="">Selecione...</option>${encoded(options)}` });
      await choose(page.locator('select#classroom'), CLASSROOM_ID);
      await expect(page.locator('select#discipline option')).toHaveCount(3);
      expect(await page.locator('select#discipline option').allInnerTexts()).toEqual(['Selecione...', 'Arte & Cultura', 'Hack']);
      expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
      await expect(page.locator('select#discipline option[onclick]')).toHaveCount(0);
    });

    test('tabela carregada, tela inteira @visual', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await expect(page).toHaveScreenshot(`grades-${pageCase.id}-table.png`, { fullPage: true });
    });
  });
}

// Só o gradesRelease: recuperação final, frequência e o que o cálculo faz com as faltas.
for (const pageCase of PAGES.filter((p) => p.kind === 'release')) {
  test.describe(`grades ${pageCase.id}: frequência e recuperação`, () => {
    test('sem recuperação final, a coluna e o campo não existem @smoke', async ({ page }) => {
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, RELEASE_N_NO_RECOVERY);
      await expect(page.locator('.grades-table thead')).not.toContainText('Recuperação Final');
      await expect(page.locator('input.rec-final')).toHaveCount(0);
      expect(await rowTexts(page.locator('.grades-table tbody tr').first())).toEqual(['1', 'Hélio Nogueira', '', '', '', '', '7.8', '83%', 'Aprovado']);
    });

    test('frequência: calculada com as aulas dadas da tabela inteira, e repetida quando não há aulas dadas @smoke', async ({ page }) => {
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, RELEASE_N);
      // aulas dadas: 20 + 10 = 30. Aluno 1: faltas 2+3 = 5 → 83%; aluno 2: faltas 1 → 96%; aluno 3: faltas 0 → 100%.
      // (parseInt do percentual: 83.33 → 83, 96.66 → 96)
      const freq = async (): Promise<string[]> => lastFinalMediaCells(page);
      expect(await freq()).toEqual(['83%', '96%', '100%']);

      // Defeito mantido: a frequência é uma variável da página, que sobrevive à recarga. Sem aulas dadas o cálculo não
      // roda, e todas as linhas mostram o último valor calculado (100%).
      await mock(page, pageCase.loadRoute, { body: RELEASE_NO_GIVEN_CLASSES });
      await pickDiscipline(page, '5');
      await expect(page.locator('.grades-table tbody tr')).toHaveCount(2);
      expect(await freq()).toEqual(['100%', '100%']);
    });

    test('sem aulas dadas desde o início, a frequência mostra 0% @smoke', async ({ page }) => {
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, RELEASE_NO_GIVEN_CLASSES);
      expect(await lastFinalMediaCells(page)).toEqual(['0%', '0%']);
    });
  });
}

// ---------------------------------------------------------------------------------------------------------------------
// Erro ao salvar (bloqueio de lançamentos, 403)
// ---------------------------------------------------------------------------------------------------------------------

const BLOCKED_MESSAGE = 'O lançamento de notas está bloqueado para este ano letivo.';

interface Locked403 {
  /** O que a tela mostra depois do erro. */
  alertText: string | null;
  frozen: boolean;
}

/**
 * Depois do R4-GRADES-01 as quatro páginas se comportam como a cópia do módulo se comportava (decisão registrada no
 * Handoff): a mensagem do servidor aparece na área de aviso e a tabela é liberada. Antes, só o gradesRelease de
 * `default` fazia isso; as outras três ficavam travadas e sem mensagem.
 */
const SAVE_403: Record<string, Locked403> = {
  'release-default': { alertText: BLOCKED_MESSAGE, frozen: false },
  'release-entry': { alertText: BLOCKED_MESSAGE, frozen: false },
  'report-default': { alertText: BLOCKED_MESSAGE, frozen: false },
  'report-entry': { alertText: BLOCKED_MESSAGE, frozen: false },
};

for (const pageCase of PAGES) {
  test.describe(`grades ${pageCase.id}: erro ao salvar`, () => {
    test('403 com mensagem do servidor @smoke', async ({ page }) => {
      const body = pageCase.kind === 'release' ? RELEASE_N : REPORT_N;
      await openPage(page, pageCase.route);
      await loadTable(page, pageCase.loadRoute, body);
      await mock(page, pageCase.saveRoute, { status: 403, json: true, body: { message: BLOCKED_MESSAGE } });
      await page.locator('#save').click();
      await page.waitForTimeout(800);

      const expected = SAVE_403[pageCase.id];
      const alert = page.locator('.js-grades-alert');
      if (expected.alertText === null) {
        await expect(alert).toBeHidden();
      } else {
        await expect(alert).toHaveText(expected.alertText);
        await expect(alert).toHaveClass(/alert-error/);
      }
      const container = page.locator('.js-grades-container');
      await expect(container).toHaveCSS('opacity', expected.frozen ? '0.4' : '1');
      await expect(container).toHaveCSS('pointer-events', expected.frozen ? 'none' : 'auto');
      // não há recarga da tabela depois do erro
      await expect(page.locator('.js-grades-alert.alert-success')).toHaveCount(0);
    });
  });
}

for (const pageCase of PAGES.filter((p) => p.kind === 'release')) {
  test(`grades ${pageCase.id}: erro 403 sem corpo JSON usa a mensagem padrão @smoke`, async ({ page }) => {
    await openPage(page, pageCase.route);
    await loadTable(page, pageCase.loadRoute, RELEASE_N);
    await mock(page, pageCase.saveRoute, { status: 403, body: 'Forbidden' });
    await page.locator('#save').click();
    await page.waitForTimeout(800);
    const alert = page.locator('.js-grades-alert');
    const expected = SAVE_403[pageCase.id];
    if (expected.alertText === null) {
      await expect(alert).toBeHidden();
    } else {
      await expect(alert).toHaveText('Você não tem permissão para salvar as notas.');
    }
  });
}
