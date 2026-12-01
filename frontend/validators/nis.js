// NIS, portado de `validateNis` de `themes/default/js/util.js`.
import { matchesRule } from './rule.js';
import { numberRules } from './educacenso.js';

/**
 * NIS: 11 dígitos. Só o tamanho é conferido; o legado não calcula o dígito verificador e isto também não.
 *
 * @param {string} nis
 * @returns {boolean}
 */
export function validateNis(nis) {
    return matchesRule(nis, numberRules.nis);
}
