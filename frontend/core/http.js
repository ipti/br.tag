import $ from 'jquery';
import { getCsrfToken } from './config.js';
import { toast } from '../ui/toast.js';

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);

/**
 * @typedef {object} HttpRequestOptions
 * @property {string} [method]
 * @property {unknown} [data] Corpo enviado em métodos de escrita (serializado por `$.param`, exceto `FormData`/`string`/`URLSearchParams`) ou query string em GET/HEAD.
 * @property {Record<string, string>} [headers]
 * @property {AbortSignal} [signal]
 * @property {boolean} [silent] Quando `true`, não exibe toast em caso de erro.
 * @property {(redirectUrl: string) => void} [onRedirect] Hook opcional para testes (padrão: `window.location.assign`).
 */

/**
 * Erro HTTP lançado por `request`/`get`/`post` quando a resposta não tem status 2xx ou ocorre falha de rede.
 */
export class HttpError extends Error {
    /**
     * @param {string} message
     * @param {{
     *   status: number,
     *   statusText: string,
     *   body: unknown,
     *   url: string,
     *   requestId: string | null,
     * }} details
     */
    constructor(message, details) {
        super(message);
        this.name = 'HttpError';
        /** @type {number} */
        this.status = details.status;
        /** @type {string} */
        this.statusText = details.statusText;
        /** @type {unknown} */
        this.body = details.body;
        /** @type {string} */
        this.url = details.url;
        /** @type {string | null} */
        this.requestId = details.requestId;
    }
}

/**
 * Verifica se a URL destino pertence comprovadamente à mesma origem da página atual (*fail-closed*).
 *
 * @param {string} targetUrl
 * @returns {boolean}
 */
function isSameOrigin(targetUrl) {
    try {
        const pageOrigin = window.location.origin;
        if (!pageOrigin || pageOrigin === 'null') {
            return false;
        }
        const parsed = new URL(targetUrl, pageOrigin);
        return parsed.origin === pageOrigin;
    } catch {
        return false;
    }
}

/**
 * Verifica se o alvo de redirecionamento de um 401 aponta para `http:`/`https:` na mesma origem
 * (impede `javascript:` XSS e open redirect).
 *
 * @param {string} redirectUrl
 * @returns {boolean}
 */
function isSafeSameOriginRedirect(redirectUrl) {
    try {
        const pageOrigin = window.location.origin;
        if (!pageOrigin || pageOrigin === 'null') {
            return false;
        }
        const parsed = new URL(redirectUrl, pageOrigin);
        const isHttp = parsed.protocol === 'http:' || parsed.protocol === 'https:';
        return isHttp && parsed.origin === pageOrigin;
    } catch {
        return false;
    }
}

/**
 * Verifica se o erro capturado é um `AbortError` (incluindo `DOMException` que não herda de `Error` em alguns ambientes).
 *
 * @param {unknown} caught
 * @returns {boolean}
 */
function isAbortError(caught) {
    return (
        caught !== null &&
        typeof caught === 'object' &&
        'name' in caught &&
        /** @type {{ name?: unknown }} */ (caught).name === 'AbortError'
    );
}

/**
 * Verifica se um mapa de cabeçalhos já possui a chave informada (case-insensitive).
 *
 * @param {Record<string, string>} headers
 * @param {string} name
 * @returns {boolean}
 */
function hasHeader(headers, name) {
    const target = name.toLowerCase();
    return Object.keys(headers).some((key) => key.toLowerCase() === target);
}

/**
 * Extrai o pathname da URL para manter o agrupamento de erros `[AJAX ERROR] <path> - <mensagem>` no Sentry.
 *
 * @param {string} targetUrl
 * @returns {string}
 */
function extractUrlPath(targetUrl) {
    try {
        return new URL(targetUrl, window.location.origin).pathname;
    } catch {
        return targetUrl || 'URL desconhecida';
    }
}

/**
 * Parse tolerante de resposta: tenta `JSON.parse` independente do `Content-Type`
 * (várias actions legadas fazem `echo json_encode(...)` com `text/html`), com fallback para texto.
 *
 * @param {string} text
 * @returns {unknown}
 */
function parseTolerantResponse(text) {
    if (text === '') {
        return null;
    }
    try {
        return JSON.parse(text);
    } catch {
        return text;
    }
}

/**
 * Extrai uma mensagem legível do corpo de erro ou do status HTTP.
 *
 * @param {unknown} body
 * @param {string} fallback
 * @returns {string}
 */
function extractErrorMessage(body, fallback) {
    if (body && typeof body === 'object' && !Array.isArray(body)) {
        const record = /** @type {Record<string, unknown>} */ (body);
        if (typeof record.message === 'string' && record.message.trim() !== '') {
            return record.message;
        }
        if (typeof record.error === 'string' && record.error.trim() !== '') {
            return record.error;
        }
    }
    return fallback || 'Erro na requisição';
}

/**
 * Relata a falha ao Sentry (`window.Sentry` ou legado `window.Raven`) sem quebrar quando nenhum SDK está carregado.
 * Mantém o prefixo `[AJAX ERROR] <path> - <mensagem>` do `common.js`.
 *
 * @param {HttpError} error
 * @param {string} method
 * @returns {void}
 */
function reportToSentry(error, method) {
    const urlPath = extractUrlPath(error.url);
    const sentryMessage = `[AJAX ERROR] ${urlPath} - ${error.statusText || error.message || 'Erro AJAX'}`;
    const responsePreview =
        typeof error.body === 'string'
            ? error.body.substring(0, 500)
            : error.body !== null && error.body !== undefined
              ? JSON.stringify(error.body).substring(0, 500)
              : '';

    const context = {
        tags: {
            url: urlPath,
            method,
            status: error.status || 'unknown',
        },
        extra: {
            method,
            url: urlPath,
            status: error.status,
            statusText: error.statusText,
            requestId: error.requestId,
            responseText: responsePreview,
        },
    };

    if (window.Sentry && typeof window.Sentry.captureMessage === 'function') {
        window.Sentry.captureMessage(sentryMessage, context);
        return;
    }

    if (window.Raven && typeof window.Raven.captureMessage === 'function') {
        window.Raven.captureMessage(sentryMessage, context);
    }
}

/**
 * Anexa parâmetros serializados por `$.param` a uma URL de leitura (`GET`/`HEAD`), preservando eventual `#hash`.
 *
 * @param {string} targetUrl
 * @param {unknown} data
 * @returns {string}
 */
function appendQueryParams(targetUrl, data) {
    if (data === undefined || data === null) {
        return targetUrl;
    }
    const qs = typeof data === 'string' ? data : $.param(/** @type {Record<string, unknown>} */ (data));
    if (qs === '') {
        return targetUrl;
    }

    const hashIndex = targetUrl.indexOf('#');
    const basePart = hashIndex === -1 ? targetUrl : targetUrl.slice(0, hashIndex);
    const hashPart = hashIndex === -1 ? '' : targetUrl.slice(hashIndex);
    const separator = basePart.includes('?') ? '&' : '?';

    return `${basePart}${separator}${qs}${hashPart}`;
}

/**
 * Executa uma requisição HTTP via `fetch` compatível com o backend Yii 1.1 do TAG:
 * - `credentials: 'same-origin'` e `X-Requested-With: XMLHttpRequest`;
 * - `X-CSRF-Token` em métodos fora de GET/HEAD/OPTIONS para a mesma origem (fail-closed);
 * - corpo `application/x-www-form-urlencoded` via `$.param` (aninhamento PHP);
 * - parse tolerante (independente de `Content-Type`);
 * - 401 same-origin com `{ redirect }` seguro (mesma origem `http:`/`https:`) navega e rejeita sem toast nem Sentry;
 * - `AbortError` é relançado sem toast nem Sentry;
 * - demais erros lançam `HttpError`, exibem toast (salvo `silent: true`) e reportam ao Sentry protegido.
 *
 * @param {string} targetUrl
 * @param {HttpRequestOptions} [options]
 * @returns {Promise<unknown>}
 */
export async function request(targetUrl, options = {}) {
    const method = (options.method ?? 'GET').toUpperCase();
    const sameOrigin = isSameOrigin(targetUrl);

    /** @type {Record<string, string>} */
    const headers = { ...(options.headers ?? {}) };

    if (!hasHeader(headers, 'X-Requested-With')) {
        headers['X-Requested-With'] = 'XMLHttpRequest';
    }

    if (!SAFE_METHODS.has(method) && sameOrigin && !hasHeader(headers, 'X-CSRF-Token')) {
        const csrfToken = getCsrfToken();
        if (csrfToken !== '') {
            headers['X-CSRF-Token'] = csrfToken;
        }
    }

    let finalUrl = targetUrl;
    /** @type {BodyInit | undefined} */
    let body;

    if (SAFE_METHODS.has(method)) {
        finalUrl = appendQueryParams(targetUrl, options.data);
    } else if (options.data !== undefined && options.data !== null) {
        if (options.data instanceof FormData || options.data instanceof URLSearchParams) {
            body = options.data;
        } else {
            body =
                typeof options.data === 'string'
                    ? options.data
                    : $.param(/** @type {Record<string, unknown>} */ (options.data));
            if (!hasHeader(headers, 'Content-Type')) {
                headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
            }
        }
    }

    /** @type {Response} */
    let response;
    try {
        response = await fetch(finalUrl, {
            method,
            credentials: 'same-origin',
            headers,
            body,
            signal: options.signal,
        });
    } catch (caught) {
        if (isAbortError(caught)) {
            throw caught;
        }
        const message = caught instanceof Error ? caught.message : 'Erro de rede';
        const networkError = new HttpError(message, {
            status: 0,
            statusText: message,
            body: null,
            url: finalUrl,
            requestId: null,
        });
        if (!options.silent) {
            toast.error(message);
        }
        reportToSentry(networkError, method);
        throw networkError;
    }

    const rawText = await response.text();
    const parsedBody = parseTolerantResponse(rawText);
    const requestId = response.headers.get('X-Request-ID');

    if (
        sameOrigin &&
        response.status === 401 &&
        parsedBody &&
        typeof parsedBody === 'object' &&
        !Array.isArray(parsedBody)
    ) {
        const redirect = /** @type {Record<string, unknown>} */ (parsedBody).redirect;
        if (typeof redirect === 'string' && redirect !== '' && isSafeSameOriginRedirect(redirect)) {
            const navigate = options.onRedirect ?? ((href) => window.location.assign(href));
            navigate(redirect);
            throw new HttpError('Sessão expirada', {
                status: 401,
                statusText: response.statusText || 'Unauthorized',
                body: parsedBody,
                url: finalUrl,
                requestId,
            });
        }
    }

    if (!response.ok) {
        const fallback = response.statusText || `Erro HTTP ${response.status}`;
        const message = extractErrorMessage(parsedBody, fallback);
        const httpError = new HttpError(message, {
            status: response.status,
            statusText: response.statusText,
            body: parsedBody,
            url: finalUrl,
            requestId,
        });
        if (!options.silent) {
            toast.error(message);
        }
        reportToSentry(httpError, method);
        throw httpError;
    }

    return parsedBody;
}

/**
 * Atalho para `request(url, { method: 'GET', data: params })`.
 *
 * @param {string} targetUrl
 * @param {unknown} [params]
 * @param {Omit<HttpRequestOptions, 'method' | 'data'>} [options]
 * @returns {Promise<unknown>}
 */
export function get(targetUrl, params, options = {}) {
    return request(targetUrl, { ...options, method: 'GET', data: params });
}

/**
 * Atalho para `request(url, { method: 'POST', data })`.
 *
 * @param {string} targetUrl
 * @param {unknown} [data]
 * @param {Omit<HttpRequestOptions, 'method' | 'data'>} [options]
 * @returns {Promise<unknown>}
 */
export function post(targetUrl, data, options = {}) {
    return request(targetUrl, { ...options, method: 'POST', data });
}
