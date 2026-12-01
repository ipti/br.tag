import DOMPurify from 'dompurify';

const RAW_BRAND = Symbol('tag.rawHtml');

/**
 * Representa um fragmento de HTML já confiável/sanitizado que não deve ser escapado por `html`.
 */
class RawHtml {
    /**
     * @param {string} markup
     */
    constructor(markup) {
        /** @type {string} */
        this.value = markup;
        /** @type {true} */
        this[RAW_BRAND] = true;
    }

    /**
     * @returns {string}
     */
    toString() {
        return this.value;
    }
}

/** @type {Record<string, string>} */
const ESCAPE_MAP = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
};

/**
 * Escapa caracteres especiais de HTML (`&`, `<`, `>`, `"`, `'`).
 *
 * @param {string} value
 * @returns {string}
 */
export function escapeHtml(value) {
    return value.replace(/[&<>"']/g, (char) => ESCAPE_MAP[char]);
}

/**
 * Marca um trecho de HTML confiável (por exemplo, saída de `sanitize()` ou sub-template já montado por `html`)
 * para ser interpolado sem novo escape em `html`.
 *
 * @param {string} markup
 * @returns {RawHtml}
 */
export function raw(markup) {
    return new RawHtml(String(markup));
}

/**
 * Verifica se um valor foi criado por `raw()`.
 *
 * @param {unknown} value
 * @returns {value is RawHtml}
 */
export function isRawHtml(value) {
    return value instanceof RawHtml || Boolean(value && typeof value === 'object' && RAW_BRAND in value);
}

/**
 * Converte um valor interpolado para string segura.
 *
 * @param {unknown} value
 * @returns {string}
 */
function renderValue(value) {
    if (value === null || value === undefined || value === false) {
        return '';
    }
    if (Array.isArray(value)) {
        return value.map(renderValue).join('');
    }
    if (isRawHtml(value)) {
        return value.value;
    }
    return escapeHtml(String(value));
}

/**
 * Tagged template literal que escapa todas as interpolações por padrão, aceita arrays e `null`/`undefined`,
 * e preserva fragmentos marcados com `raw()`.
 *
 * @param {TemplateStringsArray} strings
 * @param {...unknown} values
 * @returns {string}
 */
export function html(strings, ...values) {
    let output = strings[0] ?? '';
    for (let i = 0; i < values.length; i += 1) {
        output += renderValue(values[i]);
        output += strings[i + 1] ?? '';
    }
    return output;
}

/**
 * Sanitiza HTML não confiável usando DOMPurify e devolve uma string segura.
 *
 * @param {string} dirtyHtml
 * @param {import('dompurify').Config} [config]
 * @returns {string}
 */
export function sanitize(dirtyHtml, config) {
    return String(DOMPurify.sanitize(String(dirtyHtml), { ...config, RETURN_DOM: false, RETURN_DOM_FRAGMENT: false }));
}
