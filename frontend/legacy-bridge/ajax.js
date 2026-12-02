// Comportamentos globais de AJAX que o `themes/default/js/common.js` instalava em todo `$.ajax`/`$.post`/`$.getJSON`:
// o token CSRF, o cursor de espera e o relato de erro (401 com redirecionamento e Sentry/Raven).
import $ from 'jquery';
import { getCsrfToken } from '../core/config.js';

const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);

/**
 * Prefilter do jQuery que acrescenta `X-CSRF-Token` (do `<meta name="csrf-token">`, via `core/config.js`) nas
 * requisições de escrita para o mesmo domínio. É um prefilter e não um `$.ajaxSetup` de propósito: o `beforeSend`
 * passado numa chamada substitui o do `ajaxSetup`, e o prefilter não é substituído. Vale para `$.ajax`, `$.post` e
 * `$.getJSON`, sem editar nenhuma chamada.
 *
 * @param {JQuery.AjaxSettings} options
 * @param {JQuery.AjaxSettings} _originalOptions
 * @param {JQuery.jqXHR} jqXHR
 * @returns {void}
 */
export function csrfPrefilter(options, _originalOptions, jqXHR) {
    if (options.crossDomain) {
        return;
    }
    const method = String(options.type || 'GET').toUpperCase();
    if (SAFE_METHODS.has(method)) {
        return;
    }
    const token = getCsrfToken();
    if (token !== '') {
        jqXHR.setRequestHeader('X-CSRF-Token', token);
    }
}

/**
 * Texto de um erro para o relato: mensagem de `Error`, o próprio texto, JSON ou `Object.prototype.toString`.
 *
 * @param {unknown} input
 * @returns {string}
 */
function safeToString(input) {
    if (input instanceof Error) {
        return input.message;
    }
    if (typeof input === 'string') {
        return input;
    }
    try {
        return JSON.stringify(input);
    } catch {
        return Object.prototype.toString.call(input);
    }
}

/**
 * @param {unknown} text
 * @param {number} end
 * @returns {string}
 */
function snippet(text, end) {
    return typeof text === 'string' ? text.substring(0, end) : '';
}

/**
 * Tratador do evento `ajaxError` do jQuery: um 401 com `{"redirect": "..."}` navega para lá; os demais erros (menos
 * `abort`) vão para o Sentry (`[AJAX ERROR] <caminho> - <erro>`, com as mesmas tags e extras do `common.js`). Sem o SDK
 * Raven na página (bloqueado, ou ainda não carregado) não faz nada, em vez de lançar `ReferenceError`.
 *
 * @param {JQuery.Event} _event
 * @param {JQuery.jqXHR} jqxhr
 * @param {JQuery.AjaxSettings & { _startTime?: number }} ajaxSettings
 * @param {unknown} thrownError
 * @returns {void}
 */
export function handleAjaxError(_event, jqxhr, ajaxSettings, thrownError) {
    if (jqxhr.status === 401) {
        try {
            const response = JSON.parse(jqxhr.responseText);
            if (response.redirect) {
                window.location.href = response.redirect;
                return;
            }
        } catch {
            // JSON inválido: segue para o relato.
        }
    }

    const requestId = jqxhr?.getResponseHeader?.('X-Request-ID');
    let urlPath = ajaxSettings?.url || 'URL desconhecida';
    try {
        urlPath = new URL(urlPath, window.location.origin).pathname;
    } catch {
        // Se não for uma URL válida, mantém como está.
    }

    const reason = safeToString(thrownError || jqxhr.statusText || 'Erro AJAX');
    if (reason === 'abort') {
        return;
    }

    const client = window.Raven;
    if (client && typeof client.captureMessage === 'function') {
        client.captureMessage(`[AJAX ERROR] ${urlPath} - ${reason}`, {
            tags: {
                url: urlPath,
                method: ajaxSettings?.type || 'GET',
                status: jqxhr?.status || 'unknown',
            },
            extra: {
                method: ajaxSettings?.type,
                url: urlPath,
                data: ajaxSettings?.data,
                status: jqxhr?.status,
                statusText: jqxhr?.statusText,
                readyState: jqxhr?.readyState,
                headers: jqxhr?.getAllResponseHeaders?.() || 'N/A',
                responseSnippet: snippet(jqxhr?.responseText, 200),
                fullResponse: snippet(jqxhr?.responseText, 1000),
                requestId,
                durationMs: ajaxSettings?._startTime ? Date.now() - ajaxSettings._startTime : null,
                timestamp: new Date().toISOString(),
            },
        });
    }
}

/**
 * Instala o prefilter de CSRF, o cursor de espera (`ajaxSend`/`ajaxComplete`) e o tratador de `ajaxError`.
 *
 * @returns {void}
 */
export function installAjaxBehaviors() {
    $.ajaxPrefilter(csrfPrefilter);
    $(document).on('ajaxSend', () => {
        $('body').css('cursor', 'wait');
        $('a').css('cursor', 'wait');
    });
    $(document).on('ajaxComplete', () => {
        $('body').css('cursor', 'auto');
        $('a').css('cursor', 'pointer');
    });
    $(document).on('ajaxError', handleAjaxError);
}
