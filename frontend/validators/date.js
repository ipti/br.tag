// Validação de data, hora e ano, portada de `themes/default/js/util.js` (`dateRules`, `validateDate`, `validateTime`,
// `validateYear`, `stringToDate` e `validateBirthdayPerson`).
//
// Porte fiel, com os defeitos do original (veja o Handoff do R3-FRONT-02): `isValidDate` aceita 31/02 e 31/04 e o ano
// de dois dígitos, e `isValidBirthday` depende de como o navegador lê "dd/mm/aaaa".
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * Regras de data e hora. Espelham `dateRules` do `util.js`.
 */
export const dateRules = Object.freeze({
    time: /^([01][0-9]|2[0-3]):[0-5][0-9]:?([0-5][0-9])?$/,
    date: /^(0[1-9]|[12][0-9]|3[01])\/(0[1-9]|1[012])\/([12][0-9]{3}|[0-9]{2})$/,
});

/**
 * Data no formato dd/mm/aaaa: dia 01 a 31, mês 01 a 12 e ano de 4 dígitos (começando em 1 ou 2) ou de 2 dígitos.
 * **Não confere o calendário**: 31/02 e 31/04 passam.
 *
 * @param {string} date
 * @returns {boolean}
 */
export function isValidDate(date) {
    return matchesRule(date, dateRules.date);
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

/**
 * Aniversário de pessoa: a data casa com `isValidDate` e o ano lido pelo navegador está entre 1918 e 1999.
 *
 * Porte fiel de um defeito: `new Date("dd/mm/aaaa")` lê o texto como mês/dia/ano. Com dia maior que 12 o navegador
 * devolve data inválida e a função recusa; com dia até 12 ela troca dia e mês (o ano continua certo).
 *
 * @param {string} date
 * @returns {boolean}
 */
export function isValidBirthday(date) {
    if (!isValidDate(date)) {
        return false;
    }
    const year = new Date(date).getFullYear();
    const parsed = Number.parseInt(String(year), 10);

    return parsed >= 1918 && parsed <= 1999;
}
