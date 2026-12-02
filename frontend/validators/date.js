// Validação de data, hora e ano, portada de `themes/default/js/util.js` (`dateRules`, `validateDate`, `validateTime`,
// `validateYear` e `stringToDate`).
//
// Diferenças deliberadas em relação ao legado (issues #1308, #1309 e #1310, decididas pelo produto):
//  - `isValidDate` confere o calendário (31/02, 31/04 e 29/02 em ano que não é bissexto são recusadas);
//  - `isValidDate` exige ano de 4 dígitos (o legado aceitava "15/03/90", e quem completava o século era o navegador);
//  - `validateBirthdayPerson` não foi portada: nenhum arquivo do repositório a chamava, e ela lia "dd/mm/aaaa" como
//    mês/dia/ano (recusava dia maior que 12) e fixava a faixa de anos em 1918 a 1999.
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * Regras de data e hora. `time` espelha o `dateRules` do `util.js`; `date` é só o formato (dd/mm/aaaa com ano de
 * 4 dígitos começando em 1 ou 2): o calendário é conferido por `isValidDate`.
 */
export const dateRules = Object.freeze({
    time: /^([01][0-9]|2[0-3]):[0-5][0-9]:?([0-5][0-9])?$/,
    date: /^(0[1-9]|[12][0-9]|3[01])\/(0[1-9]|1[012])\/([12][0-9]{3})$/,
});

/**
 * @param {number} year
 * @returns {boolean}
 */
function isLeapYear(year) {
    return (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
}

/**
 * @param {number} month 1 a 12
 * @param {number} year
 * @returns {number} quantos dias o mês tem naquele ano
 */
function daysInMonth(month, year) {
    if (month === 2) {
        return isLeapYear(year) ? 29 : 28;
    }

    return [4, 6, 9, 11].includes(month) ? 30 : 31;
}

/**
 * Data no formato dd/mm/aaaa, com ano de 4 dígitos (começando em 1 ou 2), que **existe no calendário**: 31/02, 31/04 e
 * 29/02 de ano que não é bissexto não passam.
 *
 * @param {string} date
 * @returns {boolean}
 */
export function isValidDate(date) {
    if (!matchesRule(date, dateRules.date)) {
        return false;
    }
    const [day, month, year] = date.split('/').map(Number);

    return day <= daysInMonth(month, year);
}

/**
 * Hora no formato hh:mm ou hh:mm:ss.
 *
 * @param {string} time
 * @returns {boolean}
 */
export function isValidTime(time) {
    return matchesRule(time, dateRules.time);
}

/**
 * Ano só com dígitos entre `min` e `max` (padrão: 1900 e o ano corrente).
 *
 * @param {string} year
 * @param {number} [min]
 * @param {number} [max]
 * @returns {boolean}
 */
export function isValidYear(year, min = 1900, max = new Date().getFullYear()) {
    // O legado compara o texto com número (`year >= min`): para texto só de dígitos, `Number(year)` é o mesmo.
    return matchesRule(year, numberRules.num) && Number(year) >= min && Number(year) <= max;
}

/**
 * @typedef {object} DateParts
 * @property {string} day
 * @property {string} month
 * @property {string} year
 * @property {string} asianStr `aaaa/mm/dd`
 */

/**
 * Separa "dd/mm/aaaa" em partes. Sem validar nada: o texto é fatiado em "/" como está. Devolve `undefined` se o texto
 * for `undefined` (o legado chama com `$(el).val()`, que pode ser `undefined`).
 *
 * @param {string | undefined} str
 * @returns {DateParts | undefined}
 */
export function stringToDate(str) {
    if (str === undefined) {
        return undefined;
    }
    const [day, month, year] = str.split('/');

    return { day, month, year, asianStr: `${year}/${month}/${day}` };
}
