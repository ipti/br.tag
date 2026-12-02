import $ from 'jquery';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { installLegacyBridge } from './install.js';
import { createLegacyWindow, stubPlugins } from './testing/legacy-window.js';

// As funções puras expostas pela ponte dão o MESMO resultado que as do `util.js` real, para os mesmos argumentos.
// Onde o legado devolvia o valor cru do `&&` (`null`, `false`, a lista do `match`), a ponte devolve booleano (decisão do
// R3-FRONT-02, "retorno booleano aceito"): compara-se a verdade do valor, e os objetos (`validateCpf`, `stringToDate`)
// por igualdade profunda.

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;

beforeAll(async () => {
    legacy = await createLegacyWindow();
    stubPlugins($);
    installLegacyBridge();
});

afterAll(() => {
    legacy.close();
});

/**
 * @param {string} name
 * @param {unknown[]} args
 * @returns {{ legacy: any, bridge: any }}
 */
function both(name, args) {
    const bridgeFn = /** @type {(...a: unknown[]) => unknown} */ (
        /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[name]
    );
    // As `const` do util.js (`buscar`) não são propriedades da janela, mas qualquer script as enxerga pelo nome.
    const legacyFn = /** @type {(...a: unknown[]) => unknown} */ (legacy.run(name));
    // Chamados com o `this` da própria janela, como o navegador faria com um global.
    return { legacy: legacyFn.apply(legacy.window, args), bridge: bridgeFn.apply(window, args) };
}

const TEXTS = [
    '',
    ' ',
    'a',
    'A',
    'JOSE',
    'jose da silva',
    'MARIA DA SILVA',
    'José Ângelo',
    '12345678',
    '00000000',
    '11111111',
    '12345-678',
    '1234567890',
    '12345678901',
    '52998224725',
    '00000000191',
    '11111111111',
    '5299822472',
    '123456789012345',
    'a@b.co',
    'a@b',
    '@b.co',
    'RUA A, 12 - CENTRO',
    'Rua a',
    'AB',
    'ABCD',
    'A'.repeat(101),
    '15',
    '9',
    '85999887766',
    '999998888',
    '12:30',
    '23:59:59',
    '24:00',
    '31/12/1990',
    '31/02/2020',
    '15/03/26',
    '15/13/2020',
    '1990',
    '2100',
    'abcd',
];

/** Funções de um argumento de texto que o legado usa como validação (verdadeiro/falso). */
const TRUTHY_ONE_ARGUMENT = [
    'validateLogin',
    'validatePassword',
    'validateCount',
    'validateRG',
    'validateTime',
    'validateSchoolName',
    'validateClassroomName',
    'validateCEP',
    'validateInstructorAddress',
    'validateInstructorAddressNumber',
    'validateInstructorAddressComplement',
    'validateInstructorAddressNeighborhood',
    'validateStudentAddress',
    'validateStudentAddressNumber',
    'validateStudentAddressComplement',
    'validateStudentAddressNeighborhood',
    'validateDDD',
    'validatePhone',
    'validateEmail',
    'validateNis',
    'validateCns',
    'numbersNotEqual',
];

describe('legacy-bridge: funções puras iguais às do util.js', () => {
    for (const name of TRUTHY_ONE_ARGUMENT) {
        it(`${name}: mesmo resultado (por verdade) em ${TEXTS.length} entradas`, () => {
            for (const text of TEXTS) {
                const { legacy: expected, bridge: actual } = both(name, [text]);

                expect(Boolean(actual), `${name}(${JSON.stringify(text)})`).toBe(Boolean(expected));
            }
        });
    }

    // validateDate mudou de propósito (issues #1308 e #1309): confere o calendário e exige ano de 4 dígitos. Nas demais
    // entradas continua igual ao legado.
    it('validateDate: igual ao legado, menos datas que não existem e ano de 2 dígitos (recusadas)', () => {
        const REFUSED_NOW = new Set(['31/02/2020', '15/03/26']);
        for (const text of TEXTS) {
            const { legacy: expected, bridge: actual } = both('validateDate', [text]);

            expect(Boolean(actual), `validateDate(${JSON.stringify(text)})`).toBe(
                REFUSED_NOW.has(text) ? false : Boolean(expected),
            );
        }
        expect(both('validateDate', ['31/02/2020']).legacy).toBeTruthy();
        expect(both('validateDate', ['15/03/26']).legacy).toBeTruthy();
    });

    it('validateBirthdayPerson deixou de existir na ponte (nenhum chamador; issue #1310)', () => {
        expect(
            /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window)).validateBirthdayPerson,
        ).toBeUndefined();
    });

    it('validateCpf devolve o mesmo objeto {valid, message}', () => {
        for (const text of TEXTS) {
            const { legacy: expected, bridge: actual } = both('validateCpf', [text]);

            expect(actual, text).toEqual(expected);
        }
    });

    it('validateYear (com e sem limites)', () => {
        for (const text of TEXTS) {
            for (const limits of [[], [1990, 2010], [2000]]) {
                const { legacy: expected, bridge: actual } = both('validateYear', [text, ...limits]);

                expect(Boolean(actual), `validateYear(${JSON.stringify([text, ...limits])})`).toBe(Boolean(expected));
            }
        }
    });

    it('validateAddress (com limite)', () => {
        for (const text of TEXTS) {
            for (const max of [5, 20, 100]) {
                const { legacy: expected, bridge: actual } = both('validateAddress', [text, max]);

                expect(Boolean(actual), `validateAddress(${JSON.stringify(text)}, ${max})`).toBe(Boolean(expected));
            }
        }
    });

    it('rule (texto e expressão)', () => {
        const patterns = [/^[0-9]+$/, /a/, /^$/, /^[A-Z]{4,}$/];
        for (const text of TEXTS) {
            for (const pattern of patterns) {
                const { legacy: expected, bridge: actual } = both('rule', [text, pattern]);

                expect(Boolean(actual), `rule(${JSON.stringify(text)}, ${pattern})`).toBe(Boolean(expected));
            }
        }
    });

    it('stringToDate: mesmo objeto, e undefined para undefined', () => {
        for (const text of [...TEXTS, undefined]) {
            const { legacy: expected, bridge: actual } = both('stringToDate', [text]);

            expect(actual, String(text)).toEqual(expected);
        }
    });

    it('compareSimilarName', () => {
        const names = ['MARIA DA SILVA', 'MARIA DA SILVA SANTOS', 'JOSE LIMA', 'ANA MARIA DA SILVA', 'maria silva', ''];
        for (const a of names) {
            for (const b of names) {
                const { legacy: expected, bridge: actual } = both('compareSimilarName', [a, b]);

                expect(actual, `${a} x ${b}`).toBe(expected);
            }
        }
    });

    it('anoMinMax, changeNameLength, pad, isset e decodeHtml', () => {
        for (const args of [
            [1918, 1999, 1990],
            [1918, 1999, 1918],
            [1918, 1999, 1999],
            [1918, 1999, 1917],
            [1918, 1999, 2000],
            [1918, 1999, '1990'],
            [1918, 1999, 2000],
            [1918, 1999, 'abc'],
            [1, 1, ''],
        ]) {
            const { legacy: expected, bridge: actual } = both('anoMinMax', args);
            expect(actual, JSON.stringify(args)).toBe(expected);
        }
        for (const args of [
            ['MARIA DA SILVA', 8],
            ['MARIA', 10],
            ['', 3],
        ]) {
            const { legacy: expected, bridge: actual } = both('changeNameLength', args);
            expect(actual, JSON.stringify(args)).toBe(expected);
        }
        for (const args of [
            ['5', 3],
            [7, 4],
            ['abc', 2],
            ['', 2],
        ]) {
            const { legacy: expected, bridge: actual } = both('pad', args);
            expect(actual, JSON.stringify(args)).toBe(expected);
        }
        for (const value of [undefined, null, 'undefined', 0, '', 'a', false, []]) {
            const { legacy: expected, bridge: actual } = both('isset', [value]);
            expect(actual, String(value)).toBe(expected);
        }
        for (const text of ['&amp;', '&lt;b&gt;x&lt;/b&gt;', '<b>x</b> &amp; y', '&nbsp;a', 'sem entidade', '&#65;']) {
            const { legacy: expected, bridge: actual } = both('decodeHtml', [text]);
            expect(actual, text).toBe(expected);
        }
    });

    it('decodeHtml não cria elementos nem executa nada (o conteúdo de <textarea> é só texto)', () => {
        const probe = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window));
        probe.__decoded = false;

        const out = /** @type {(h: string) => string} */ (probe.decodeHtml)(
            '<img src=x onerror="window.__decoded=true">',
        );

        expect(out).toBe('<img src=x onerror="window.__decoded=true">');
        expect(probe.__decoded).toBe(false);
    });

    it('buscar e template', () => {
        const dados = { a: { x: 1, y: 2 }, b: { x: 3 } };
        for (const args of [
            [dados, 'a', 2],
            [dados, 'a', 3],
            [dados, 'b', 3],
        ]) {
            const { legacy: expected, bridge: actual } = both('buscar', args);
            expect(actual, JSON.stringify(args)).toEqual(expected);
        }

        const tag = /** @type {(s: TemplateStringsArray, ...v: unknown[]) => string} */ (
            /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window)).template
        );
        const legacyTag = legacy.run('template');
        expect(tag`<td>${'a'}</td>\n${1 + 1}`).toBe(legacyTag`<td>${'a'}</td>\n${1 + 1}`);
        // Não escapa nada (o `String.raw`): para HTML com valor de fora, `TAG.html.html`.
        expect(tag`<b>${'<i>'}</b>`).toBe('<b><i></b>');
    });

    it('os objetos de regras têm as mesmas chaves e expressões', () => {
        for (const name of ['dateRules', 'stringRules', 'numberRules']) {
            const expected = /** @type {Record<string, RegExp>} */ (legacy.window[name]);
            const actual = /** @type {Record<string, RegExp>} */ (
                /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (window))[name]
            );

            expect(Object.keys(actual).sort(), name).toEqual(Object.keys(expected).sort());
            // O legado escrevia `\/` e `\.` dentro de conjuntos; as expressões novas tiram a barra inútil. Compara-se o
            // texto sem essas barras dos dois lados (o comportamento já é conferido nos testes de validators).
            /** @param {RegExp} pattern */
            const plain = (pattern) => pattern.source.replaceAll(String.raw`\/`, '/').replaceAll(String.raw`\.`, '.');
            // Mudaram de propósito: dateRules.date (ano de 4 dígitos, #1309) e stringRules.personName (#1311).
            const changed = new Set(['dateRules.date', 'stringRules.personName']);
            for (const key of Object.keys(expected)) {
                if (changed.has(`${name}.${key}`)) {
                    expect(plain(actual[key]), `${name}.${key}`).not.toBe(plain(expected[key]));
                    continue;
                }
                expect(plain(actual[key]), `${name}.${key}`).toBe(plain(expected[key]));
            }
        }
    });
});
