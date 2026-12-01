import { describe, expect, it } from 'vitest';
import { dateRules, isValidBirthday, isValidDate, isValidTime, isValidYear, stringToDate } from './date.js';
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
    it('dateRules são as mesmas expressões do legado', () => {
        expect(dateRules.date.source).toBe(legacy.dateRules.date.source);
        expect(dateRules.time.source).toBe(legacy.dateRules.time.source);
    });

    describe('isValidDate (validateDate)', () => {
        it.each([
            ['data comum', '15/03/1990'],
            ['29/02 em ano bissexto', '29/02/2020'],
            ['29/02 em ano não bissexto (o legado aceita)', '29/02/2019'],
            ['31/02 (o legado aceita)', '31/02/2020'],
            ['31/04 (o legado aceita)', '31/04/2020'],
            ['dia 00', '00/03/1990'],
            ['dia 32', '32/03/1990'],
            ['mês 00', '15/00/1990'],
            ['mês 13', '15/13/1990'],
            ['ano de 2 dígitos (o legado aceita)', '15/03/90'],
            ['ano de 3 dígitos', '15/03/199'],
            ['ano de 5 dígitos', '15/03/19900'],
            ['ano 0999', '15/03/0999'],
            ['ano 3000', '15/03/3000'],
            ['ano 2999', '15/03/2999'],
            ['sem barras', '15031990'],
            ['com hífen', '15-03-1990'],
            ['vazio', ''],
            ['com espaço no fim', '15/03/1990 '],
            ['com quebra de linha no fim', '15/03/1990\n'],
        ])('bate com o legado: %s', (_name, date) => {
            expectSame(date, legacy.validateDate(date), isValidDate(date));
        });

        it('2.000 datas semeadas dão o mesmo resultado do legado', () => {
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
                expectSame(text, legacy.validateDate(text), isValidDate(text));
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

    describe('isValidBirthday (validateBirthdayPerson)', () => {
        it.each([
            ['dia até 12 em 1990', '05/03/1990'],
            ['dia maior que 12 em 1990 (o navegador não lê dd/mm)', '25/03/1990'],
            ['1918 (limite inferior)', '05/03/1918'],
            ['1917', '05/03/1917'],
            ['1999 (limite superior)', '05/03/1999'],
            ['2000', '05/03/2000'],
            ['ano de 2 dígitos', '05/03/90'],
            ['data inválida pelo formato', '5/3/1990'],
            ['vazio', ''],
        ])('bate com o legado: %s', (_name, date) => {
            expectSame(date, legacy.validateBirthdayPerson(date), isValidBirthday(date));
        });

        it('1.000 datas semeadas dão o mesmo resultado do legado', () => {
            const random = createRandom(17);
            const pad = (/** @type {number} */ n) => String(n).padStart(2, '0');
            for (let i = 0; i < 1000; i++) {
                const date = `${pad(random.int(1, 31))}/${pad(random.int(1, 12))}/${random.int(1900, 2020)}`;
                expectSame(date, legacy.validateBirthdayPerson(date), isValidBirthday(date));
            }
        });
    });
});
