// Funções puras do `themes/default/js/util.js` que não têm equivalente em `frontend/validators/`. Portadas sem mudar
// o resultado; as que o `util.js` declarava como globais são expostas pela ponte (`index.js`) com o mesmo nome.

/**
 * `changeNameLength` do util.js: corta o texto em `limit` caracteres, com reticências.
 *
 * @param {string} name
 * @param {number} limit
 * @returns {string}
 */
export function changeNameLength(name, limit) {
    return name.length > limit ? name.substring(0, limit - 3) + '...' : name;
}

/**
 * `numbersNotEqual` do util.js: algum caractere é diferente do primeiro? (vazio ou de um caractere: `false`.)
 *
 * @param {string} num
 * @returns {boolean}
 */
export function numbersNotEqual(num) {
    let aux = num[0];
    for (let i = 1; i < num.length; i++) {
        if (num[i] === aux) {
            aux = num[i];
        } else {
            return true;
        }
    }
    return false;
}

/**
 * `anoMinMax` do util.js: o ano (lido com `parseInt`) está entre `min` e `max`?
 *
 * @param {number} min
 * @param {number} max
 * @param {string | number} ano
 * @returns {boolean}
 */
export function anoMinMax(min, max, ano) {
    const year = Number.parseInt(String(ano), 10);
    return year >= min && year <= max;
}

/**
 * `isset` do util.js. Mantém o defeito de comparar com o TEXTO 'undefined' (`undefined != 'undefined'` é verdadeiro, então
 * só o `!= null` recusa `undefined`; o texto "undefined" também é recusado).
 *
 * @param {unknown} variable
 * @returns {boolean}
 */
export function isset(variable) {
    return variable != 'undefined' && variable != null;
}

/**
 * `pad` do util.js: completa à esquerda com zeros até `max` caracteres.
 *
 * @param {string | number} str
 * @param {number} max
 * @returns {string}
 */
export function pad(str, max) {
    const text = str.toString();
    return text.length < max ? pad('0' + text, max) : text;
}

/**
 * `decodeHtml` do util.js: decodifica as entidades de um texto HTML (`&amp;` vira `&`). As tags NÃO são interpretadas:
 * o `<textarea>` trata o conteúdo como texto, então nada é executado nem criado.
 *
 * @param {string} html
 * @returns {string}
 */
export function decodeHtml(html) {
    const txt = document.createElement('textarea');
    // eslint-disable-next-line no-unsanitized/property -- o conteúdo de <textarea> é só texto (RCDATA): não vira DOM.
    txt.innerHTML = html;
    return txt.value;
}

/**
 * `buscar` do util.js (uma `const` global): devolve `dados[chave]` se algum valor dele for `conteudo`, senão `null`.
 *
 * @param {Record<string, Record<string, unknown>>} dados
 * @param {string} chave
 * @param {unknown} conteudo
 * @returns {Record<string, unknown> | null}
 */
export function buscar(dados, chave, conteudo) {
    const item = dados[chave];
    return Object.values(item).indexOf(conteudo) !== -1 ? item : null;
}

/**
 * `template` do common.js (uma `const` global): tagged template que só junta os pedaços, SEM escapar nada (o
 * `String.raw`). Para HTML com valores de fora, use `TAG.html.html`, que escapa.
 *
 * @param {TemplateStringsArray} strings
 * @param {...unknown} values
 * @returns {string}
 */
export function template(strings, ...values) {
    return String.raw({ raw: strings }, ...values);
}
