import { getLayoutConfig } from './config.js';

/** Nome do parâmetro de rota do `CUrlManager` (`$routeVar = 'r'`). */
const ROUTE_VAR = 'r';

/**
 * @typedef {string | number | boolean | null | undefined | unknown[] | Record<string, unknown>} UrlParamValue
 */

/**
 * Reproduz `urlencode()` do PHP (RFC 1738 / application/x-www-form-urlencoded):
 * espaços viram `+`, e `! ~ * ' ( )` são percent-encoded em maiúsculas.
 *
 * @param {string} value
 * @returns {string}
 */
export function phpUrlEncode(value) {
    return encodeURIComponent(value)
        .replace(/%20/g, '+')
        .replace(/[!~*'()]/g, (char) => `%${char.charCodeAt(0).toString(16).toUpperCase()}`);
}

/**
 * Converte um valor escalar para string seguindo o cast `(string)` do PHP.
 *
 * @param {unknown} value
 * @returns {string}
 */
function phpScalarToString(value) {
    if (value === null || value === undefined || value === false) {
        return '';
    }
    if (value === true) {
        return '1';
    }
    return String(value);
}

/**
 * Serializa parâmetros no formato `CUrlManager::createPathInfo($params, '=', '&')`.
 *
 * @param {Record<string, unknown> | unknown[]} params
 * @param {string | null} [prefix]
 * @returns {string}
 */
function createPathInfo(params, prefix = null) {
    /** @type {string[]} */
    const pairs = [];
    /** @type {Array<[string, unknown]>} */
    const entries = Array.isArray(params) ? params.map((v, idx) => [String(idx), v]) : Object.entries(params);

    for (const [rawKey, value] of entries) {
        if (value === undefined) {
            continue;
        }

        const key = prefix !== null ? `${prefix}[${rawKey}]` : rawKey;

        if (value !== null && typeof value === 'object') {
            pairs.push(createPathInfo(/** @type {Record<string, unknown> | unknown[]} */ (value), key));
        } else {
            pairs.push(`${phpUrlEncode(key)}=${phpUrlEncode(phpScalarToString(value))}`);
        }
    }

    return pairs.join('&');
}

/**
 * Monta uma URL idêntica ao `Yii::app()->createUrl($route, $params)` em `urlFormat => 'get'` e
 * `showScriptName => false` (`CUrlManager::createUrlDefault`).
 *
 * @param {string} route
 * @param {Record<string, UrlParamValue>} [params]
 * @param {string} [baseUrl]
 * @returns {string}
 */
export function url(route, params = {}, baseUrl) {
    const resolvedBase = (baseUrl !== undefined ? baseUrl : getLayoutConfig().baseUrl).replace(/\/+$/, '');
    const cleanRoute = String(route).replace(/^\/+|\/+$/g, '');

    /** @type {Record<string, UrlParamValue>} */
    const normalized = {};
    let anchor = '';

    for (const [key, value] of Object.entries(params)) {
        if (key === ROUTE_VAR || value === undefined) {
            continue;
        }
        const coerced = value === null ? '' : value;
        if (key === '#') {
            anchor = `#${phpScalarToString(coerced)}`;
            continue;
        }
        normalized[key] = coerced;
    }

    const query = createPathInfo(normalized);
    let result = `${resolvedBase}/`;

    if (cleanRoute !== '') {
        result += `?${ROUTE_VAR}=${cleanRoute}`;
        if (query !== '') {
            result += `&${query}`;
        }
    } else if (query !== '') {
        result += `?${query}`;
    }

    return `${result}${anchor}`;
}
