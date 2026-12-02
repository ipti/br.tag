import $ from 'jquery';
import { describe, expect, it } from 'vitest';
import {
    decodeHtml,
    dropUndefined,
    filterFaults,
    filterReleaseGrade,
    filterReportCardGrade,
    isNumeric,
} from './legacy-helpers.js';

/**
 * O `$.isNumeric` do jQuery 1.12.4 (o da página), que o legado usava.
 *
 * @param {unknown} value
 * @returns {boolean}
 */
/* eslint-disable no-jquery/no-is-numeric -- é o oráculo da caracterização */
const legacyIsNumeric = (value) =>
    /** @type {{ isNumeric(v: unknown): boolean }} */ (/** @type {unknown} */ ($)).isNumeric(value);
/* eslint-enable no-jquery/no-is-numeric */

describe('isNumeric', () => {
    // Caracterização: o resultado é o de `$.isNumeric` do jQuery 1.12.4 (o que o legado usava) em cada caso.
    const CASES = [
        '',
        ' ',
        '0',
        '7',
        '7.5',
        '7,5',
        '-3',
        '1e3',
        '0x10',
        '0x',
        'abc',
        '12a',
        '.5',
        '5.',
        null,
        undefined,
        0,
        7.5,
        NaN,
        true,
        [],
        [5],
        {},
    ];

    it.each(CASES.map((value) => [String(JSON.stringify(value) ?? value), value]))(
        'igual ao $.isNumeric para %s',
        (_label, value) => {
            expect(isNumeric(value)).toBe(legacyIsNumeric(value));
        },
    );
});

describe('decodeHtml', () => {
    it('decodifica entidades e não interpreta tags', () => {
        expect(decodeHtml('&lt;option value=&quot;5&quot;&gt;Arte &amp;amp; Cultura&lt;/option&gt;')).toBe(
            '<option value="5">Arte &amp; Cultura</option>',
        );
        expect(decodeHtml('<img src=x onerror=alert(1)>')).toBe('<img src=x onerror=alert(1)>');
        expect(document.querySelectorAll('img')).toHaveLength(0);
    });
});

describe('dropUndefined', () => {
    it('tira as chaves undefined em qualquer profundidade e mantém a ordem e o null', () => {
        const input = {
            a: 1,
            b: undefined,
            students: [{ id: 1, rec: undefined, grades: [{ v: '7', faults: undefined }, null] }],
            c: null,
        };
        const output = dropUndefined(input);
        expect(output).toEqual({ a: 1, students: [{ id: 1, grades: [{ v: '7' }, null] }], c: null });
        expect(Object.keys(/** @type {object} */ (output))).toEqual(['a', 'students', 'c']);
    });

    it('gera o mesmo corpo que o $.ajax do jQuery (que descarta o undefined num extend profundo)', () => {
        const data = { s: [{ a: 1, b: undefined, c: null, d: '' }], e: undefined };
        expect($.param(/** @type {object} */ (dropUndefined(data)))).toBe(
            's%5B0%5D%5Ba%5D=1&s%5B0%5D%5Bc%5D=&s%5B0%5D%5Bd%5D=',
        );
    });

    it('não altera o original', () => {
        const input = { a: undefined, b: { c: undefined } };
        dropUndefined(input);
        expect(Object.keys(input)).toEqual(['a', 'b']);
    });
});

describe('filtros de digitação', () => {
    it('faltas: só número', () => {
        expect(filterFaults('12')).toBe('12');
        expect(filterFaults('12a')).toBe('');
        expect(filterFaults('')).toBe('');
        expect(filterFaults('1e3')).toBe('1e3');
    });

    it('nota do gradesRelease: uma casa decimal, qualquer inteiro', () => {
        expect(filterReleaseGrade('8.5')).toBe('8.5');
        expect(filterReleaseGrade('8.')).toBe('8.');
        expect(filterReleaseGrade('12')).toBe('12');
        expect(filterReleaseGrade('8.55')).toBe('');
        expect(filterReleaseGrade('8,5')).toBe('');
        expect(filterReleaseGrade('')).toBe('');
        expect(filterReleaseGrade('x')).toBe('');
    });

    it('nota do reportCard: de 0 a 10 e, acima de 10, vira 10', () => {
        expect(filterReportCardGrade('9')).toBe('9');
        expect(filterReportCardGrade('10')).toBe('10');
        expect(filterReportCardGrade('7.5')).toBe('7.5');
        expect(filterReportCardGrade('10.5')).toBe('10');
        expect(filterReportCardGrade('11')).toBe('');
        expect(filterReportCardGrade('7.55')).toBe('');
        expect(filterReportCardGrade('')).toBe('');
    });

    it('os filtros devolvem o mesmo que o legado para uma lista de entradas', () => {
        // O legado, escrito aqui como estava (com `$.isNumeric`), contra as funções puras.
        /** @param {string} val */
        const legacyRelease = (val) => {
            if (!legacyIsNumeric(val)) return '';
            return val.match(/^(\d+([.,]\d?)?)?$/) === null ? '' : val;
        };
        /** @param {string} val */
        const legacyReport = (val) => {
            if (!legacyIsNumeric(val)) return '';
            if (val.match(/^(10|\d)([.,]\d?)?$/) === null) return '';
            return Number(val) > 10 ? '10' : val;
        };
        for (const input of [
            '',
            '0',
            '1',
            '9.9',
            '10',
            '10.0',
            '10.5',
            '11',
            '100',
            '8.55',
            '8,5',
            'a',
            '1e3',
            '0x10',
            ' 5',
            '5 ',
            '-1',
            '.5',
        ]) {
            expect(filterReleaseGrade(input), `release ${input}`).toBe(legacyRelease(input));
            expect(filterReportCardGrade(input), `report ${input}`).toBe(legacyReport(input));
        }
    });
});
