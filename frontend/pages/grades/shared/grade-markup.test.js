import { describe, expect, it } from 'vitest';
import { parseBody } from '../../../legacy-bridge/testing/dom.js';
import { buildInputOrSelect, buildReleaseTable, buildReportCardTable } from './grade-markup.js';

/**
 * @param {string} markup
 * @returns {HTMLElement}
 */
const dom = (markup) => parseBody(document, `<table><tbody><tr>${markup}</tr></tbody></table>`);

const CONCEPTS = { 1: 'A', 2: 'B', 3: 'C' };

/**
 * @param {Array<Record<string, unknown>>} grades
 * @param {Record<string, unknown>} [extra]
 * @returns {import('./grade-markup.js').StudentRow}
 */
const student = (grades, extra = {}) =>
    /** @type {import('./grade-markup.js').StudentRow} */ ({
        enrollmentId: 9003,
        studentName: 'Hélio Nogueira',
        grades,
        ...extra,
    });

/**
 * @param {Element} row
 * @returns {string | null | undefined} a última célula `final-media` (a frequência, no gradesRelease)
 */
const lastFinalMedia = (row) => Array.from(row.querySelectorAll('td.final-media')).pop()?.textContent;

/**
 * @param {HTMLElement} root
 * @returns {Element}
 */
const firstRow = (root) => /** @type {Element} */ (root.querySelector('tbody tr'));

describe('buildInputOrSelect', () => {
    it('regra de notas: campo de texto com o valor (escapado)', () => {
        const root = dom(buildInputOrSelect('N', '7.5', undefined));
        const input = /** @type {HTMLInputElement} */ (root.querySelector('input.grade'));
        expect(input.value).toBe('7.5');
        expect(root.querySelector('td.grade-td')).not.toBeNull();

        const hostile = dom(buildInputOrSelect('N', `"><b id=x>`, undefined));
        expect(hostile.querySelector('#x')).toBeNull();
        expect(/** @type {HTMLInputElement} */ (hostile.querySelector('input.grade')).value).toBe(`"><b id=x>`);
    });

    it('regra de conceitos: select com a opção vazia e a escolhida marcada (== de propósito: número x texto)', () => {
        const root = dom(buildInputOrSelect('C', 2, CONCEPTS));
        const select = /** @type {HTMLSelectElement} */ (root.querySelector('select.grade-concept'));
        expect(select.classList.contains('final-concept')).toBe(false);
        expect(Array.from(select.options, (option) => [option.value, option.text.trim()])).toEqual([
            ['', ''],
            ['1', 'A'],
            ['2', 'B'],
            ['3', 'C'],
        ]);
        expect(select.value).toBe('2');
    });

    it('conceito final leva a classe final-concept; sem conceito marcado fica na opção vazia', () => {
        const select = /** @type {HTMLSelectElement} */ (
            dom(buildInputOrSelect('C', null, CONCEPTS, true)).querySelector('select')
        );
        expect(select.classList.contains('final-concept')).toBe(true);
        expect(select.value).toBe('');
    });

    it('o nome do conceito é escapado', () => {
        const select = /** @type {HTMLSelectElement} */ (
            dom(buildInputOrSelect('C', '', { 1: '<i>A</i> & B' })).querySelector('select')
        );
        expect(select.options[1].text.trim()).toBe('<i>A</i> & B');
        expect(select.querySelector('i')).toBeNull();
    });
});

describe('buildReleaseTable', () => {
    const unities = [{ name: '1ª Unidade' }, { name: '2ª Unidade' }];

    /**
     * @param {number} [previous]
     * @param {Record<string, unknown>} [overrides]
     * @returns {{ markup: string, frequency: number, root: HTMLElement }}
     */
    function build(previous = 0, overrides = {}) {
        const data = /** @type {import('./grade-markup.js').GradesData} */ ({
            valid: true,
            rule: 'N',
            hasRecovery: 1,
            concepts: CONCEPTS,
            unities,
            students: [
                student(
                    [
                        { value: '7.5', faults: '2', givenClasses: '20' },
                        { value: '8', faults: '3', givenClasses: '10' },
                    ],
                    { finalMedia: '7.8', recFinal: '9', situation: 'Aprovado' },
                ),
                student(
                    [
                        { value: null, faults: null, givenClasses: null },
                        { value: '', faults: '1', givenClasses: null },
                    ],
                    { enrollmentId: 9004, studentName: "  Isadora D'Ávila & Filhos ", daily_order: 5, situation: '' },
                ),
            ],
            ...overrides,
        });
        const result = buildReleaseTable(data, previous);
        return { ...result, root: parseBody(document, result.markup) };
    }

    it('monta as aulas dadas, o cabeçalho e uma linha por aluno', () => {
        const { root } = build();
        expect(
            Array.from(
                root.querySelectorAll('input[class^="givenClasses"]'),
                (input) => /** @type {HTMLInputElement} */ (input).value,
            ),
        ).toEqual(['20', '10']);
        expect(root.querySelector('table.grades-table')?.getAttribute('concept')).toBe('N');
        const heads = Array.from(root.querySelectorAll('thead th'), (th) => th.textContent?.trim());
        expect(heads).toContain('1ª Unidade');
        expect(heads).toContain('Recuperação Final');
        expect(heads).toContain('Média Final');
        expect(root.querySelectorAll('tbody tr')).toHaveLength(2);
        const second = root.querySelectorAll('tbody tr')[1];
        expect(second.querySelector('td.grade-student-order')?.textContent?.trim()).toBe('5');
        expect(second.querySelector('td.grade-student-name')?.textContent?.trim()).toBe("Isadora D'Ávila & Filhos");
        expect(root.querySelector('input.rec-final')).not.toBeNull();
    });

    it('mantém a aspa solta do colspan (o navegador lê o valor com a aspa)', () => {
        expect(build().root.querySelector('th.table-title')?.getAttribute('colspan')).toBe("14'");
    });

    it('sem recuperação final não há coluna nem campo', () => {
        const { root } = build(0, { hasRecovery: 0 });
        expect(root.querySelector('input.rec-final')).toBeNull();
        expect(Array.from(root.querySelectorAll('thead th'), (th) => th.textContent?.trim())).not.toContain(
            'Recuperação Final',
        );
    });

    it('frequência: (aulas - faltas) / aulas, truncada, com as aulas dadas do primeiro aluno de cada unidade', () => {
        // 20 + 10 = 30 aulas. Aluno 1: 5 faltas → 83,3 → 83. Aluno 2: 1 falta → 96,6 → 96.
        const { root, frequency } = build();
        expect(Array.from(root.querySelectorAll('tbody tr'), lastFinalMedia)).toEqual(['83%', '96%']);
        expect(frequency).toBe(96);
    });

    it('defeito mantido: sem aulas dadas o cálculo não roda e a tela repete o valor anterior', () => {
        const noClasses = [
            student([
                { value: '5', faults: '1', givenClasses: null },
                { value: '5', faults: '1', givenClasses: null },
            ]),
        ];
        const first = build(0, { students: noClasses });
        expect(first.frequency).toBe(0);
        expect(lastFinalMedia(firstRow(first.root))).toBe('0%');
        const carried = build(100, { students: noClasses });
        expect(lastFinalMedia(firstRow(carried.root))).toBe('100%');
        expect(carried.frequency).toBe(100);
    });

    it('regra de conceitos: select por unidade, conceito final e sem coluna de recuperação', () => {
        const data = /** @type {import('./grade-markup.js').GradesData} */ ({
            valid: true,
            rule: 'C',
            concepts: CONCEPTS,
            unities,
            students: [
                student(
                    [
                        { concept: '2', faults: '1', givenClasses: '20' },
                        { concept: '3', faults: '0', givenClasses: '10' },
                    ],
                    { finalConcept: '1' },
                ),
            ],
        });
        const root = parseBody(document, buildReleaseTable(data, 0).markup);
        expect(
            Array.from(
                root.querySelectorAll('select.grade-concept:not(.final-concept)'),
                (s) => /** @type {HTMLSelectElement} */ (s).value,
            ),
        ).toEqual(['2', '3']);
        expect(/** @type {HTMLSelectElement} */ (root.querySelector('select.final-concept')).value).toBe('1');
        expect(Array.from(root.querySelectorAll('thead th'), (th) => th.textContent?.trim())).toContain(
            'Conceito Final',
        );
    });

    it('escapa o nome do aluno e o nome da unidade', () => {
        const { root } = build(0, {
            unities: [{ name: '<u id=u>U</u>' }],
            students: [
                student([{ value: '1', faults: null, givenClasses: null }], { studentName: '<img id=x src=x>' }),
            ],
        });
        expect(root.querySelector('#u')).toBeNull();
        expect(root.querySelector('#x')).toBeNull();
        expect(root.querySelector('td.grade-student-name')?.textContent?.trim()).toBe('<img id=x src=x>');
    });
});

describe('buildReportCardTable', () => {
    const recordUrl = (/** @type {string | number} */ id) =>
        `/route/schoolreport/forms/individualRecord&enrollment_id=${id}`;

    /**
     * @param {Record<string, unknown>} [overrides]
     * @returns {HTMLElement}
     */
    function build(overrides = {}) {
        const data = /** @type {import('./grade-markup.js').GradesData} */ ({
            valid: true,
            rule: 'N',
            concepts: CONCEPTS,
            unities: [],
            students: [
                student(
                    [
                        { value: '7.5', faults: '2', givenClasses: '20' },
                        { value: '8', faults: null, givenClasses: '20' },
                        { value: '9.04', faults: '1', givenClasses: '20' },
                    ],
                    { finalMedia: '8.1' },
                ),
            ],
            ...overrides,
        });
        return parseBody(document, buildReportCardTable(data, recordUrl));
    }

    it('monta três trimestres, a ficha individual pelo endereço recebido e a média final', () => {
        const root = build();
        expect(root.querySelectorAll('input[class^="givenClasses"]')).toHaveLength(3);
        expect(root.querySelector('table.grades-table')?.classList.contains('table-striped')).toBe(true);
        const link = /** @type {HTMLAnchorElement} */ (root.querySelector('a.t-link-button--info'));
        expect(link.getAttribute('href')).toBe('/route/schoolreport/forms/individualRecord&enrollment_id=9003');
        expect(link.getAttribute('target')).toBe('_blank');
        expect(
            Array.from(root.querySelectorAll('input.grade'), (input) => /** @type {HTMLInputElement} */ (input).value),
        ).toEqual(['7.5', '8.0', '9.0']);
        expect(
            Array.from(root.querySelectorAll('input.faults'), (input) => /** @type {HTMLInputElement} */ (input).value),
        ).toEqual(['2', '', '1']);
        expect(lastFinalMedia(firstRow(root))?.trim()).toBe('8.1');
    });

    it('regra de conceitos: conceito final e situação, sem média final', () => {
        const root = build({
            rule: 'C',
            students: [
                student([{ concept: '2', faults: '1' }, { concept: null }, { concept: '1' }], {
                    finalConcept: '3',
                    situation: 'Aprovado',
                }),
            ],
        });
        expect(
            Array.from(
                root.querySelectorAll('select.grade-concept:not(.final-concept)'),
                (s) => /** @type {HTMLSelectElement} */ (s).value,
            ),
        ).toEqual(['2', '', '1']);
        expect(/** @type {HTMLSelectElement} */ (root.querySelector('select.final-concept')).value).toBe('3');
        expect(root.querySelector('td.situation')?.textContent).toBe('Aprovado');
    });

    it('com conceitos, faltar a célula do trimestre lança (como o legado)', () => {
        expect(() => build({ rule: 'C', students: [student([{ concept: '1' }])] })).toThrow();
    });

    it('com notas, faltar a célula do trimestre deixa os campos vazios', () => {
        const root = build({ students: [student([])] });
        expect(
            Array.from(root.querySelectorAll('input.grade'), (input) => /** @type {HTMLInputElement} */ (input).value),
        ).toEqual(['', '', '']);
    });
});
