import $ from 'jquery';
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { csrfPrefilter, handleAjaxError, installAjaxBehaviors } from './ajax.js';
import { setHead } from './testing/dom.js';
import { createLegacyWindow } from './testing/legacy-window.js';

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;

beforeAll(async () => {
    legacy = await createLegacyWindow();
    installAjaxBehaviors();
});

afterAll(() => {
    legacy.close();
});

afterEach(() => {
    document.head.innerHTML = '';
    window.location.hash = '';
    delete window.Raven;
    delete legacy.window.Raven;
    vi.restoreAllMocks();
});

/**
 * @param {string} token
 * @returns {void}
 */
function setCsrfMeta(token) {
    setHead(document, `<meta name="csrf-token" content="${token}">`);
}

/**
 * Um jqXHR falso que anota os headers.
 *
 * @returns {{ jqXHR: JQuery.jqXHR, headers: Record<string, string> }}
 */
function fakeXhr() {
    /** @type {Record<string, string>} */
    const headers = {};
    const jqXHR = /** @type {JQuery.jqXHR} */ (
        /** @type {unknown} */ ({
            setRequestHeader(/** @type {string} */ name, /** @type {string} */ value) {
                headers[name] = value;
            },
        })
    );

    return { jqXHR, headers };
}

describe('legacy-bridge/ajax: prefilter de CSRF', () => {
    it.each([['POST'], ['PUT'], ['DELETE'], ['PATCH'], ['post']])('%s no mesmo domínio leva o token', (type) => {
        setCsrfMeta('abc123');
        const { jqXHR, headers } = fakeXhr();

        csrfPrefilter({ type, crossDomain: false }, {}, jqXHR);

        expect(headers).toEqual({ 'X-CSRF-Token': 'abc123' });
    });

    it.each([['GET'], ['HEAD'], ['OPTIONS'], ['get'], [undefined], ['']])('%s não leva o token', (type) => {
        setCsrfMeta('abc123');
        const { jqXHR, headers } = fakeXhr();

        csrfPrefilter({ type }, {}, jqXHR);

        expect(headers).toEqual({});
    });

    it('requisição para outro domínio não leva o token', () => {
        setCsrfMeta('abc123');
        const { jqXHR, headers } = fakeXhr();

        csrfPrefilter({ type: 'POST', crossDomain: true }, {}, jqXHR);

        expect(headers).toEqual({});
    });

    it('sem a <meta> (ou com ela vazia) não manda header nenhum', () => {
        const { jqXHR, headers } = fakeXhr();
        csrfPrefilter({ type: 'POST' }, {}, jqXHR);
        setCsrfMeta('');
        csrfPrefilter({ type: 'POST' }, {}, jqXHR);

        expect(headers).toEqual({});
    });

    /**
     * Faz uma requisição de verdade pelo jQuery (com o transporte trocado por um que só devolve) e devolve os headers
     * que o transporte recebeu: prova que o prefilter está ligado e vale para `$.ajax`, `$.post` e `$.getJSON`, sem
     * editar a chamada.
     *
     * @param {(win: any) => void} send
     * @param {any} jq
     * @returns {Record<string, string>[]}
     */
    function sentHeaders(send, jq) {
        /** @type {Record<string, string>[]} */
        const seen = [];
        jq.ajaxTransport('+*', (/** @type {any} */ options) => ({
            send(/** @type {Record<string, string>} */ headers, /** @type {Function} */ complete) {
                seen.push({ ...headers, __type: options.type });
                complete(200, 'OK', { text: '{}' }, '');
            },
            abort() {},
        }));
        send(jq);

        return seen;
    }

    it('vale para $.ajax, $.post e $.getJSON, e não é perdido por um beforeSend da própria chamada', () => {
        setCsrfMeta('tok-9');
        const seen = sentHeaders((jq) => {
            jq.ajax({ url: '/a', type: 'POST', beforeSend: () => {} });
            jq.post('/b', { x: 1 });
            jq.getJSON('/c');
        }, $);

        const byType = seen.map((h) => [h.__type, h['X-CSRF-Token']]);
        expect(byType).toEqual([
            ['POST', 'tok-9'],
            ['POST', 'tok-9'],
            ['GET', undefined],
        ]);
    });
});

describe('legacy-bridge/ajax: cursor de espera', () => {
    it('ajaxSend põe o cursor wait e ajaxComplete o desfaz, como o common.js', () => {
        document.body.innerHTML = '<a href="#">x</a>';

        $(document).trigger('ajaxSend');
        expect(document.body.style.cursor).toBe('wait');
        expect(document.querySelector('a')?.style.cursor).toBe('wait');

        $(document).trigger('ajaxComplete');
        expect(document.body.style.cursor).toBe('auto');
        expect(document.querySelector('a')?.style.cursor).toBe('pointer');
    });
});

/**
 * @param {Partial<{ status: number, statusText: string, responseText: string, readyState: number }>} [overrides]
 * @returns {JQuery.jqXHR}
 */
function fakeJqxhr(overrides = {}) {
    return /** @type {JQuery.jqXHR} */ (
        /** @type {unknown} */ ({
            status: 500,
            statusText: 'Internal Server Error',
            responseText: '<html>' + 'x'.repeat(1500) + '</html>',
            readyState: 4,
            getResponseHeader: (/** @type {string} */ name) => (name === 'X-Request-ID' ? 'req-1' : null),
            getAllResponseHeaders: () => 'content-type: text/html',
            ...overrides,
        })
    );
}

/**
 * Dispara `ajaxError` no `document` da janela dada e devolve o que o Sentry recebeu (sem o `timestamp`, que muda).
 *
 * @param {any} jq
 * @param {Document} doc
 * @param {{ window: any }} sentry onde pendurar o Raven falso
 * @param {unknown[]} args jqxhr, settings, thrownError
 * @returns {Array<[string, any]>}
 */
function captured(jq, doc, sentry, args) {
    /** @type {Array<[string, any]>} */
    const calls = [];
    sentry.window.Raven = {
        captureMessage(/** @type {string} */ message, /** @type {any} */ context) {
            const { timestamp, ...extra } = context.extra;
            expect(typeof timestamp).toBe('string');
            calls.push([message, { tags: context.tags, extra }]);
        },
    };
    jq(doc).trigger('ajaxError', args);

    return calls;
}

describe('legacy-bridge/ajax: ajaxError igual ao do common.js', () => {
    const settings = { url: `http://localhost/index.php?${'r'}=student/save&id=3`, type: 'POST', data: 'a=1' };

    /** @type {Array<[string, (ErrorConstructor: ErrorConstructor) => unknown[]]>} */
    const cases = [
        ['erro 500', () => [fakeJqxhr(), settings, 'Internal Server Error']],
        [
            'erro 404 sem thrownError (usa o statusText)',
            () => [fakeJqxhr({ status: 404, statusText: 'Not Found' }), settings, ''],
        ],
        ['thrownError que é um Error', (ErrorConstructor) => [fakeJqxhr(), settings, new ErrorConstructor('falhou')]],
        ['thrownError que é objeto', () => [fakeJqxhr(), settings, { a: 1 }]],
        ['sem url nas opções', () => [fakeJqxhr(), { type: 'GET' }, 'x']],
        ['url que não é válida', () => [fakeJqxhr(), { url: 'http://', type: 'GET' }, 'x']],
        [
            '401 com JSON sem redirect',
            () => [fakeJqxhr({ status: 401, responseText: '{"a":1}' }), settings, 'Unauthorized'],
        ],
        [
            '401 com JSON inválido',
            () => [fakeJqxhr({ status: 401, responseText: 'não é json' }), settings, 'Unauthorized'],
        ],
    ];

    it.each(cases)('%s: mesma mensagem, mesmas tags e mesmos extras', (_name, build) => {
        // O `Error` precisa ser da janela de cada lado (o `instanceof Error` do legado é da janela dele).
        const expected = captured(legacy.window.jQuery, legacy.window.document, legacy, build(legacy.window.Error));
        const actual = captured($, document, { window }, build(Error));

        expect(actual).toEqual(expected);
        expect(actual.length).toBe(1);
    });

    it('abort não é relatado', () => {
        const args = [fakeJqxhr({ status: 0, statusText: 'abort' }), settings, 'abort'];

        expect(captured(legacy.window.jQuery, legacy.window.document, legacy, args)).toEqual([]);
        expect(captured($, document, { window }, args)).toEqual([]);
    });

    it('401 com {"redirect"} navega para lá e não relata (aqui, um #hash, que o jsdom aceita)', () => {
        const args = [fakeJqxhr({ status: 401, responseText: '{"redirect":"#entrar"}' }), settings, 'Unauthorized'];

        expect(captured(legacy.window.jQuery, legacy.window.document, legacy, args)).toEqual([]);
        expect(legacy.window.location.hash).toBe('#entrar');

        expect(captured($, document, { window }, args)).toEqual([]);
        expect(window.location.hash).toBe('#entrar');
    });

    it('sem o Raven na página (CDN bloqueado) não lança, nem no legado nem na ponte', () => {
        const args = [fakeJqxhr(), settings, 'Internal Server Error'];

        expect(() => legacy.window.jQuery(legacy.window.document).trigger('ajaxError', args)).not.toThrow();
        expect(() => $(document).trigger('ajaxError', args)).not.toThrow();
    });

    it('com um Raven sem captureMessage também não lança', () => {
        window.Raven = /** @type {any} */ ({});

        expect(() => handleAjaxError(/** @type {any} */ ({}), fakeJqxhr(), settings, 'x')).not.toThrow();
    });

    it('durationMs usa o _startTime das opções, quando existe', () => {
        const now = vi.spyOn(Date, 'now').mockReturnValue(5000);
        /** @type {any[]} */
        const calls = [];
        window.Raven = /** @type {any} */ ({
            captureMessage: (/** @type {string} */ _m, /** @type {any} */ c) => calls.push(c),
        });

        handleAjaxError(/** @type {any} */ ({}), fakeJqxhr(), { ...settings, _startTime: 4200 }, 'x');

        expect(calls[0].extra.durationMs).toBe(800);
        now.mockRestore();
    });
});
