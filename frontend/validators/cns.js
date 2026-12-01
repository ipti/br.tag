// CNS (cartão nacional de saúde), portado de `validateCns` de `themes/default/js/util.js`.
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * CNS: 15 dígitos. Só o tamanho é conferido; o legado não calcula o dígito verificador e isto também não.
 *
 * @param {string} cns
 * @returns {boolean}
 */
export function validateCns(cns) {
    return matchesRule(cns, numberRules.cns);
}
