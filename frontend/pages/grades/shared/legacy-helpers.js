// Funções puras que as telas de notas (gradesRelease e reportCard) tinham soltas no escopo global, em `functions.js`, em
// `common.js` e em `util.js`. Cada uma mantém o comportamento do original (os testes comparam com o jQuery 1.12.4),
// inclusive o que parece defeito.

/**
 * Igual a `$.isNumeric` do jQuery 1.12.4 (`!isArray(x) && (x - Number.parseFloat(x) + 1) >= 0`): aceita `"1e3"` e `"0x10"`,
 * recusa `""`, `null` e arrays. A página não usa o `$.isNumeric` direto (depreciado no jQuery 3).
 *
 * @param {unknown} value
 * @returns {boolean}
 */
export function isNumeric(value) {
    const text = value && String(value);
    return !Array.isArray(value) && Number(text) - Number.parseFloat(String(text)) + 1 >= 0;
}

/**
 * `decodeHtml` do `util.js`: decodifica as entidades de um texto (`&lt;` vira `<`). As tags NÃO são interpretadas: o
 * `<textarea>` trata o conteúdo como texto, então nada é executado nem criado. O servidor manda a lista de disciplinas
 * com `htmlspecialchars` em cada `<option>` (menos o primeiro), e a página decodifica e sanitiza.
 *
 * @param {string} text
 * @returns {string}
 */
export function decodeHtml(text) {
    const area = document.createElement('textarea');
    // eslint-disable-next-line no-unsanitized/property -- o conteúdo de <textarea> é só texto (RCDATA): não vira DOM.
    area.innerHTML = text;
    return area.value;
}

/**
 * O `$.ajax` do jQuery faz um `extend` profundo nas opções e descarta o que for `undefined` (um `.val()` de seletor vazio,
 * por exemplo); o `$.param` direto, que o `core/http` usa, mandaria a chave vazia. Para o servidor receber o mesmo corpo de
 * antes (ex.: sem `finalConcept` na regra de notas), esta função devolve uma cópia sem as chaves `undefined`, em qualquer
 * profundidade e na mesma ordem. `null` é mantido (vira chave vazia, como no jQuery).
 *
 * @param {unknown} value
 * @returns {unknown}
 */
export function dropUndefined(value) {
    if (Array.isArray(value)) {
        return value.map((item) => dropUndefined(item));
    }
    if (value !== null && typeof value === 'object') {
        /** @type {Record<string, unknown>} */
        const copy = {};
        for (const [key, item] of Object.entries(value)) {
            if (item !== undefined) {
                copy[key] = dropUndefined(item);
            }
        }
        return copy;
    }
    return value;
}

/**
 * Filtro do campo de faltas (`keyup`): só vale número; qualquer outra coisa limpa o campo inteiro.
 *
 * @param {string} value
 * @returns {string}
 */
export function filterFaults(value) {
    return isNumeric(value) ? value : '';
}

/**
 * Filtro do campo de nota do gradesRelease e da recuperação final: número com no máximo uma casa decimal.
 *
 * @param {string} value
 * @returns {string}
 */
export function filterReleaseGrade(value) {
    if (!isNumeric(value)) {
        return '';
    }
    return /^(\d+([.,]\d?)?)?$/.test(value) ? value : '';
}

/**
 * Filtro do campo de nota do reportCard: de 0 a 10 com no máximo uma casa decimal; acima de 10 (ex.: `10.5`) vira `10`.
 *
 * @param {string} value
 * @returns {string}
 */
export function filterReportCardGrade(value) {
    if (!isNumeric(value)) {
        return '';
    }
    if (!/^(10|\d)([.,]\d?)?$/.test(value)) {
        return '';
    }
    return Number(value) > 10 ? '10' : value;
}
