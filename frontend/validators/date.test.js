import { describe, expect, it } from 'vitest';
import { dateRules, isValidDate, isValidTime, isValidYear, stringToDate } from './date.js';
import { loadLegacyUtil } from './testing/legacy-util.js';
import { createRandom } from './testing/random.js';

const legacy = loadLegacyUtil();

/**
 * Compara por verdade: o legado devolve `null`, `false` ou `true`; o novo devolve sempre booleano.
 *
 * @param {string} label
 * @param {unknown} legacyResult
 * @param {boolean} newResult
 */
function expectSame(label, legacyResult, newResult) {
    expect(typeof newResult, label).toBe('boolean');
    expect(newResult, label).toBe(Boolean(legacyResult));
}

describe('validators/date.js: caracterização contra o themes/default/js/util.js', () => {
    it('dateRules.time é a mesma expressão do legado; dateRules.date mudou de propósito (ano de 4 dígitos, #1309)', () => {
        expect(dateRules.time.source).toBe(legacy.dateRules.time.source);
        expect(dateRules.date.source).not.toBe(legacy.dateRules.date.source);
    });

    describe('isValidDate (validateDate): calendário e ano de 4 dígitos (issues #1308 e #1309)', () => {
        it.each([
            ['data comum', '15/03/1990', true],
            ['29/02 em ano bissexto', '29/02/2020', true],
            ['29/02 em século bissexto (2000)', '29/02/2000', true],
            ['29/02 em ano não bissexto', '29/02/2019', false],
            ['29/02 em 1900 (século que não é bissexto)', '29/02/1900', false],
            ['30/02', '30/02/2020', false],
            ['31/02', '31/02/2020', false],
            ['31/04', '31/04/2020', false],
            ['31/06', '31/06/2020', false],
            ['31/09', '31/09/2020', false],
            ['31/11', '31/11/2020', false],
            ['31/01', '31/01/2020', true],
            ['31/12', '31/12/2020', true],
            ['30/04', '30/04/2020', true],
            ['dia 00', '00/03/1990', false],
            ['dia 32', '32/03/1990', false],
            ['mês 00', '15/00/1990', false],
            ['mês 13', '15/13/1990', false],
            ['ano de 2 dígitos', '15/03/90', false],
            ['ano 00', '15/03/00', false],
            ['ano de 3 dígitos', '15/03/199', false],
            ['ano de 5 dígitos', '15/03/19900', false],
            ['ano 0999', '15/03/0999', false],
            ['ano 3000', '15/03/3000', false],
            ['ano 2999', '15/03/2999', true],
            ['sem barras', '15031990', false],
            ['com hífen', '15-03-1990', false],
            ['vazio', '', false],
            ['com espaço no fim', '15/03/1990 ', false],
            ['com quebra de linha no fim', '15/03/1990\n', false],
        ])('%s: %j', (_name, date, expected) => {
            expect(isValidDate(date)).toBe(expected);
        });

        it('o legado (congelado) aceitava o que o novo recusa: datas que não existem e ano de 2 dígitos', () => {
            for (const date of ['31/02/2020', '31/04/2020', '29/02/2019', '15/03/90', '01/01/99']) {
                expect(legacy.validateDate(date), date).toBeTruthy();
                expect(isValidDate(date), date).toBe(false);
            }
        });

        /**
         * Independente do código novo: monta a data com `Date.UTC` e confere que ela volta igual.
         *
         * @param {string} text
         * @returns {boolean}
         */
        function existsInCalendar(text) {
            const match = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(text);
            if (match === null) {
                return false;
            }
            const [day, month, year] = [match[1], match[2], match[3]].map(Number);
            const date = new Date(Date.UTC(year, month - 1, day));

            return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day;
        }

        it('2.000 datas semeadas: o que o legado aceita, menos o que não existe no calendário ou não tem ano de 4 dígitos', () => {
            const random = createRandom(20261201);
            const pad = (/** @type {number} */ n) => String(n).padStart(2, '0');

            for (let i = 0; i < 2000; i++) {
                let text;
                if (i % 4 === 3) {
                    text = random.text('0123456789/- ', 0, 12);
                } else {
                    const year = random.pick([
                        String(random.int(1900, 2099)),
                        pad(random.int(0, 99)),
                        String(random.int(0, 999)),
                        String(random.int(0, 99999)),
                    ]);
                    text = `${pad(random.int(0, 34))}/${pad(random.int(0, 14))}/${year}`;
                }
                const expected = Boolean(legacy.validateDate(text)) && existsInCalendar(text);

                expect(isValidDate(text), text).toBe(expected);
            }
        });
    });

    describe('isValidTime (validateTime)', () => {
        it.each(['00:00', '23:59', '24:00', '12:60', '12:30:45', '12:30:', '12:30:61', '9:30', '', '12-30', '12:30\n'])(
            'bate com o legado: %j',
            (time) => {
                expectSame(time, legacy.validateTime(time), isValidTime(time));
            },
        );

        it('1.000 horas semeadas dão o mesmo resultado do legado', () => {
            const random = createRandom(11);
            for (let i = 0; i < 1000; i++) {
                const time = random.text('0123456789:', 0, 9);
                expectSame(time, legacy.validateTime(time), isValidTime(time));
            }
        });
    });

    describe('isValidYear (validateYear)', () => {
        const currentYear = new Date().getFullYear();

        it.each([
            ['1900', undefined, undefined],
            ['1899', undefined, undefined],
            [String(currentYear), undefined, undefined],
            [String(currentYear + 1), undefined, undefined],
            ['', undefined, undefined],
            ['abcd', undefined, undefined],
            ['01990', undefined, undefined],
            ['1990', 1991, undefined],
            ['1990', undefined, 1989],
            ['1990', 1990, 1990],
            ['2000', 1990, 2010],
        ])('bate com o legado: %j (min %s, max %s)', (year, min, max) => {
            expectSame(year, legacy.validateYear(year, min, max), isValidYear(year, min, max));
        });

        it('1.000 anos semeados dão o mesmo resultado do legado', () => {
            const random = createRandom(13);
            for (let i = 0; i < 1000; i++) {
                const year = random.text('0123456789a', 0, 5);
                const min = random.pick([undefined, 1800, 1950, 2000]);
                const max = random.pick([undefined, 2010, 2100, 1990]);
                expectSame(year, legacy.validateYear(year, min, max), isValidYear(year, min, max));
            }
        });
    });

    describe('stringToDate', () => {
        it.each(['15/03/1990', '1/2/3', '15/03', '15', '', '15/03/1990/extra', 'sem barra'])(
            'bate com o legado: %j',
            (text) => {
                expect(stringToDate(text)).toEqual(legacy.stringToDate(text));
            },
        );

        it('devolve undefined para undefined, como o legado', () => {
            expect(stringToDate(undefined)).toBeUndefined();
            expect(legacy.stringToDate(undefined)).toBeUndefined();
        });

        it('monta a data no formato asiático', () => {
            expect(stringToDate('15/03/1990')).toEqual({
                day: '15',
                month: '03',
                year: '1990',
                asianStr: '1990/03/15',
            });
        });
    });
});
