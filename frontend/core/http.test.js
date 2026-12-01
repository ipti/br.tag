import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { get, HttpError, post, request } from './http.js';
import { clearToasts } from '../ui/toast.js';

/**
 * Cria um objeto Response minimalista para mock de fetch.
 *
 * @param {string} bodyText
 * @param {{ status?: number, statusText?: string, headers?: Record<string, string> }} [init]
 * @returns {Response}
 */
function makeResponse(bodyText, init = {}) {
    const status = init.status ?? 200;
    const headers = new Headers(init.headers ?? {});
    return new Response(bodyText, {
        status,
        statusText: init.statusText ?? (status >= 200 && status < 300 ? 'OK' : 'Error'),
        headers,
    });
}

describe('core/http.js', () => {
    /** @type {ReturnType<typeof vi.fn>} */
    let fetchMock;

    beforeEach(() => {
        clearToasts();
        document.head.innerHTML = '';
        document.body.innerHTML = '';

        const meta = document.createElement('meta');
        meta.name = 'csrf-token';
        meta.content = 'tok-csrf-123';
        document.head.appendChild(meta);

        fetchMock = vi.fn();
        vi.stubGlobal('fetch', fetchMock);
        delete window.Sentry;
        delete window.Raven;
    });

    afterEach(() => {
        clearToasts();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        delete window.Sentry;
        delete window.Raven;
    });

    it('envia credentials same-origin, X-Requested-With, X-CSRF-Token e corpo $.param em POST', async () => {
        fetchMock.mockResolvedValueOnce(
            makeResponse('{"ok":true}', { headers: { 'Content-Type': 'text/html; charset=UTF-8' } }),
        );

        const data = await post('/endpoint', {
            abilities: [1, 2],
            Model: { name: 'Ana Silva' },
        });

        expect(data).toEqual({ ok: true });
        expect(fetchMock).toHaveBeenCalledTimes(1);

        const [calledUrl, init] = fetchMock.mock.calls[0];
        expect(calledUrl).toBe('/endpoint');
        expect(init.method).toBe('POST');
        expect(init.credentials).toBe('same-origin');
        expect(init.headers['X-Requested-With']).toBe('XMLHttpRequest');
        expect(init.headers['X-CSRF-Token']).toBe('tok-csrf-123');
        expect(init.headers['Content-Type']).toContain('application/x-www-form-urlencoded');
        expect(decodeURIComponent(init.body)).toBe('abilities[]=1&abilities[]=2&Model[name]=Ana+Silva');
    });

    it('não envia X-CSRF-Token em GET nem em POST cross-origin', async () => {
        fetchMock.mockResolvedValueOnce(makeResponse('{"items":[]}'));
        await get('/list', { page: 2 });

        const [getUrl, getInit] = fetchMock.mock.calls[0];
        expect(getUrl).toBe('/list?page=2');
        expect(getInit.headers['X-CSRF-Token']).toBeUndefined();
        expect(getInit.headers['X-Requested-With']).toBe('XMLHttpRequest');

        fetchMock.mockResolvedValueOnce(makeResponse('ok'));
        await post('https://externo.exemplo/api', { x: 1 });

        const [, crossInit] = fetchMock.mock.calls[1];
        expect(crossInit.headers['X-CSRF-Token']).toBeUndefined();
    });

    it('envia FormData sem sobrescrever Content-Type e tolera resposta texto puro ou vazia', async () => {
        const fd = new FormData();
        fd.append('file', 'conteudo');

        fetchMock.mockResolvedValueOnce(makeResponse('salvo com sucesso'));
        const textResult = await post('/upload', fd);
        expect(textResult).toBe('salvo com sucesso');

        const [, init] = fetchMock.mock.calls[0];
        expect(init.body).toBe(fd);
        expect(init.headers['Content-Type']).toBeUndefined();

        fetchMock.mockResolvedValueOnce(makeResponse(''));
        expect(await get('/empty')).toBeNull();
    });

    it('navega em 401 com {redirect} e rejeita com HttpError sem toast e sem Sentry', async () => {
        const sentrySpy = vi.fn();
        window.Sentry = { captureMessage: sentrySpy };
        const onRedirect = vi.fn();

        fetchMock.mockResolvedValueOnce(
            makeResponse(JSON.stringify({ redirect: '/login' }), { status: 401, statusText: 'Unauthorized' }),
        );

        await expect(post('/protegido', { a: 1 }, { onRedirect })).rejects.toBeInstanceOf(HttpError);

        expect(onRedirect).toHaveBeenCalledWith('/login');
        expect(document.querySelectorAll('.t-toast')).toHaveLength(0);
        expect(sentrySpy).not.toHaveBeenCalled();
    });

    it('lança HttpError com status/body/url/requestId, mostra toast e relata ao Sentry ou Raven', async () => {
        const ravenSpy = vi.fn();
        window.Raven = { captureMessage: ravenSpy };

        fetchMock.mockResolvedValueOnce(
            makeResponse(JSON.stringify({ message: 'Registro inválido' }), {
                status: 422,
                statusText: 'Unprocessable Entity',
                headers: { 'X-Request-ID': 'req-abc-99' },
            }),
        );

        /** @type {unknown} */
        let caughtError = null;
        try {
            await post('/salvar', { a: 1 });
        } catch (err) {
            caughtError = err;
        }

        expect(caughtError).toBeInstanceOf(HttpError);
        const httpErr = /** @type {HttpError} */ (caughtError);
        expect(httpErr.status).toBe(422);
        expect(httpErr.body).toEqual({ message: 'Registro inválido' });
        expect(httpErr.url).toBe('/salvar');
        expect(httpErr.requestId).toBe('req-abc-99');

        const toasts = document.querySelectorAll('.t-toast--error');
        expect(toasts).toHaveLength(1);
        expect(toasts[0].textContent).toContain('Registro inválido');

        expect(ravenSpy).toHaveBeenCalledTimes(1);
        const [sentryMsg, sentryCtx] = ravenSpy.mock.calls[0];
        expect(sentryMsg).toBe('[AJAX ERROR] /salvar - Unprocessable Entity');
        expect(sentryCtx.tags.status).toBe(422);
        expect(sentryCtx.extra.requestId).toBe('req-abc-99');
    });

    it('respeita silent: true e não quebra sem window.Sentry/window.Raven', async () => {
        fetchMock.mockResolvedValueOnce(makeResponse('Erro interno', { status: 500, statusText: 'Server Error' }));

        await expect(request('/quebra', { method: 'POST', silent: true })).rejects.toMatchObject({
            name: 'HttpError',
            status: 500,
        });

        expect(document.querySelectorAll('.t-toast')).toHaveLength(0);
    });

    it('relança AbortError (inclusive DOMException de AbortController real) sem toast e sem Sentry', async () => {
        const sentrySpy = vi.fn();
        window.Sentry = { captureMessage: sentrySpy };
        const controller = new AbortController();
        const abortErr = new DOMException('Aborted', 'AbortError');
        fetchMock.mockRejectedValueOnce(abortErr);
        controller.abort();

        await expect(get('/cancelado', undefined, { signal: controller.signal })).rejects.toBe(abortErr);
        expect(document.querySelectorAll('.t-toast')).toHaveLength(0);
        expect(sentrySpy).not.toHaveBeenCalled();
    });

    it('preserva #hash ao anexar query params em GET', async () => {
        fetchMock.mockResolvedValueOnce(makeResponse('{"ok":true}'));

        await get('/pagina?a=1#secao', { page: 2 });

        const [calledUrl] = fetchMock.mock.calls[0];
        expect(calledUrl).toBe('/pagina?a=1&page=2#secao');
    });

    it('envia X-CSRF-Token em PUT/DELETE sem duplicar cabeçalho case-insensitive', async () => {
        fetchMock.mockResolvedValueOnce(makeResponse('{"updated":true}'));
        await request('/item/1', { method: 'PUT', data: { name: 'Novo' } });
        expect(fetchMock.mock.calls[0][1].headers['X-CSRF-Token']).toBe('tok-csrf-123');

        fetchMock.mockResolvedValueOnce(makeResponse('{"deleted":true}'));
        await request('/item/1', { method: 'DELETE', headers: { 'x-csrf-token': 'custom-tok' } });
        const deleteHeaders = fetchMock.mock.calls[1][1].headers;
        expect(deleteHeaders['x-csrf-token']).toBe('custom-tok');
        expect(deleteHeaders['X-CSRF-Token']).toBeUndefined();
    });

    it('rejeita redirecionamento 401 inseguro (javascript: ou outro domínio) e trata 401 sem redirect como HttpError', async () => {
        const onRedirect = vi.fn();

        fetchMock.mockResolvedValueOnce(
            makeResponse(JSON.stringify({ redirect: 'javascript:alert(1)' }), { status: 401 }),
        );
        await expect(post('/protegido', { a: 1 }, { onRedirect, silent: true })).rejects.toBeInstanceOf(HttpError);
        expect(onRedirect).not.toHaveBeenCalled();

        fetchMock.mockResolvedValueOnce(
            makeResponse(JSON.stringify({ redirect: 'https://atacante.exemplo/phish' }), { status: 401 }),
        );
        await expect(post('/protegido', { a: 1 }, { onRedirect, silent: true })).rejects.toBeInstanceOf(HttpError);
        expect(onRedirect).not.toHaveBeenCalled();

        fetchMock.mockResolvedValueOnce(
            makeResponse(JSON.stringify({ error: 'Não autorizado' }), { status: 401, statusText: 'Unauthorized' }),
        );
        await expect(post('/protegido', { a: 1 }, { onRedirect })).rejects.toMatchObject({ status: 401 });
        expect(onRedirect).not.toHaveBeenCalled();
        expect(document.querySelectorAll('.t-toast--error')).toHaveLength(1);
    });

    it('define Content-Type form-urlencoded para strings serializadas (ex.: $(form).serialize()) e respeita override', async () => {
        fetchMock.mockResolvedValueOnce(makeResponse('{"saved":true}'));
        await post('/salvar-form', 'Student[name]=Ana&id=1');

        const [, formInit] = fetchMock.mock.calls[0];
        expect(formInit.body).toBe('Student[name]=Ana&id=1');
        expect(formInit.headers['Content-Type']).toBe('application/x-www-form-urlencoded; charset=UTF-8');

        fetchMock.mockResolvedValueOnce(makeResponse('{"saved":true}'));
        await post('/salvar-json', '{"a":1}', { headers: { 'content-type': 'application/json' } });

        const [, jsonInit] = fetchMock.mock.calls[1];
        expect(jsonInit.headers['content-type']).toBe('application/json');
        expect(jsonInit.headers['Content-Type']).toBeUndefined();
    });

    it('converte falha de rede em HttpError status 0 com toast e relato ao window.Sentry', async () => {
        const sentrySpy = vi.fn();
        window.Sentry = { captureMessage: sentrySpy };
        fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'));

        await expect(post('/offline', { a: 1 })).rejects.toMatchObject({
            name: 'HttpError',
            status: 0,
            message: 'Failed to fetch',
        });

        expect(document.querySelectorAll('.t-toast--error')).toHaveLength(1);
        expect(sentrySpy).toHaveBeenCalledTimes(1);
        expect(sentrySpy.mock.calls[0][0]).toBe('[AJAX ERROR] /offline - Failed to fetch');
    });
});
