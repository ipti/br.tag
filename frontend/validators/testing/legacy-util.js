// Carrega o `themes/default/js/util.js` REAL no jsdom para os testes de caracterização rodarem o código antigo e o novo
// lado a lado. O arquivo é lido como texto (`?raw`) e avaliado no escopo global, como o navegador faz com um
// `<script>` clássico: as `function` e as `var` do arquivo viram propriedades de `window`.
import utilSource from '../../legacy-bridge/testing/legacy/util.legacy.txt?raw';

/**
 * Qualquer função do `util.js`: o legado não tem tipos.
 *
 * @typedef {(...args: any[]) => any} LegacyFunction
 */

/**
 * O que o `util.js` deixa no escopo global e os testes usam.
 *
 * @typedef {object} LegacyUtil
 * @property {Record<string, RegExp>} dateRules
 * @property {Record<string, RegExp>} stringRules
 * @property {Record<string, RegExp>} numberRules
 * @property {LegacyFunction} validateYear
 * @property {LegacyFunction} validateLogin
 * @property {LegacyFunction} validatePassword
 * @property {LegacyFunction} validateCount
 * @property {LegacyFunction} validateRG
 * @property {LegacyFunction} validateDate
 * @property {LegacyFunction} validateTime
 * @property {LegacyFunction} stringToDate
 * @property {LegacyFunction} validateSchoolName
 * @property {LegacyFunction} validateClassroomName
 * @property {LegacyFunction} validateCEP
 * @property {LegacyFunction} validateAddress
 * @property {LegacyFunction} validateInstructorAddress
 * @property {LegacyFunction} validateInstructorAddressNumber
 * @property {LegacyFunction} validateInstructorAddressComplement
 * @property {LegacyFunction} validateInstructorAddressNeighborhood
 * @property {LegacyFunction} validateStudentAddress
 * @property {LegacyFunction} validateStudentAddressNumber
 * @property {LegacyFunction} validateStudentAddressComplement
 * @property {LegacyFunction} validateStudentAddressNeighborhood
 * @property {LegacyFunction} validateDDD
 * @property {LegacyFunction} validatePhone
 * @property {LegacyFunction} validateEmail
 * @property {LegacyFunction} validateBirthdayPerson
 * @property {LegacyFunction} compareSimilarName
 * @property {LegacyFunction} validateNamePerson
 * @property {LegacyFunction} validateCpf
 * @property {LegacyFunction} validateNis
 * @property {LegacyFunction} validateCns
 */

/** @type {LegacyUtil | undefined} */
let loaded;

/**
 * Avalia o `util.js` uma vez por arquivo de teste (avaliar de novo reexecutaria o arquivo e reatribuiria as globais) e
 * devolve as funções e as regras que ele definiu. Diferença para o navegador: num `eval` indireto os `const` do arquivo
 * (`origin`, `pathname`, `buscar`) ficam no escopo do próprio `eval`, e só as `function` e as `var` viram propriedades
 * de `window`; no `<script>` clássico os `const` também seriam globais.
 *
 * @returns {LegacyUtil}
 */
export function loadLegacyUtil() {
    if (loaded === undefined) {
        window.eval(utilSource);
        loaded = /** @type {LegacyUtil} */ (/** @type {unknown} */ (window));
    }

    return loaded;
}
