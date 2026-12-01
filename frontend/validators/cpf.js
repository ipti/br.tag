// CPF, portado de `validateCpf` de `themes/default/js/util.js`.
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * @typedef {object} CpfStatus
 * @property {boolean} valid
 * @property {string} message
 */

/** As 10 sequências repetidas que o legado recusa mesmo com os dígitos verificadores certos. */
const REPEATED_DIGITS = [
    '00000000000',
    '11111111111',
    '22222222222',
    '33333333333',
    '44444444444',
    '55555555555',
    '66666666666',
    '77777777777',
    '88888888888',
    '99999999999',
];

/**
 * Dígito verificador do CPF para os primeiros `length` dígitos (9 ou 10), com os pesos 10..2 ou 11..2.
 *
 * @param {string} cpf
 * @param {number} length
 * @returns {number}
 */
function checkDigit(cpf, length) {
    let sum = 0;
    for (let i = 0; i < length; i++) {
        sum += Number(cpf.charAt(i)) * (length + 1 - i);
    }
    const rest = sum % 11;

    return rest < 2 ? 0 : 11 - rest;
}

/**
 * Valida um CPF informado só com dígitos (11). Devolve `{valid, message}` como o legado, com a mesma mensagem.
 *
 * Recusa as 10 sequências repetidas, o `00000000191` (que o legado recusa à parte, embora os dígitos fechem) e
 * qualquer coisa que não tenha 11 dígitos. O legado repete no fim as checagens de `00000000000` e do formato, que
 * nunca mudam o resultado; elas não foram portadas.
 *
 * @param {string} cpf
 * @returns {CpfStatus}
 */
export function validateCpf(cpf) {
    const invalid = { valid: false, message: 'Informe um CPF válido. Deve possuir apenas números.' };

    if (REPEATED_DIGITS.includes(cpf) || !matchesRule(cpf, numberRules.cpf)) {
        return invalid;
    }

    if (checkDigit(cpf, 9) !== Number(cpf.charAt(9)) || checkDigit(cpf, 10) !== Number(cpf.charAt(10))) {
        return invalid;
    }

    if (cpf === '00000000191') {
        return invalid;
    }

    return { valid: true, message: 'Válido' };
}
