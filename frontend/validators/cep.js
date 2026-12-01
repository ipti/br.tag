// CEP, portado de `validateCEP` e `numbersNotEqual` de `themes/default/js/util.js`.
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * Algum caractere é diferente do primeiro? Texto vazio ou de um caractere só devolve `false`.
 *
 * @param {string} text
 * @returns {boolean}
 */
function hasDifferentCharacters(text) {
    for (let i = 1; i < text.length; i++) {
        if (text[i] !== text[0]) {
            return true;
        }
    }

    return false;
}

/**
 * CEP com 8 dígitos que não sejam todos iguais (`00000000` não vale).
 *
 * @param {string} cep
 * @returns {boolean}
 */
export function validateCep(cep) {
    return hasDifferentCharacters(cep) && matchesRule(cep, numberRules.cep);
}
