import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { clearToasts } from '../../ui/toast.js';
import { INBOX_INDEX, INBOX_MARKREAD, INBOX_RECENT, INBOX_UNREADCOUNT, url } from '../../routes/notifications.js';
import { formatDate, initNotificationBell, POLL_INTERVAL, renderDropdown } from './bell.js';

const UNREAD_URL = url(INBOX_UNREADCOUNT);
const RECENT_URL = url(INBOX_RECENT);
const MARK_READ_URL = url(INBOX_MARKREAD);
const LOGIN_URL = url('site/login');

/**
 * @param {unknown} body
 * @param {number} [status]
 * @returns {Response}
 */
function json(body, status = 200) {
    return new Response(JSON.stringify(body), { status, statusText: status === 200 ? 'OK' : 'Error' });
}

/** Espera as promessas pendentes (fetch mockado, `text()` e os `then` do sino). */
async function flush() {
    await vi.advanceTimersByTimeAsync(0);
}

/**
 * @returns {HTMLElement}
 */
function badge() {
    return /** @type {HTMLElement} */ (document.querySelector('#notification-badge'));
}

/**
 * @returns {HTMLElement}
 */
function dropdown() {
    return /** @type {HTMLElement} */ (document.querySelector('#notification-dropdown'));
}

describe('components/notifications/bell.js', () => {
    /** @type {ReturnType<typeof vi.fn>} */
    let fetchMock;
    /** @type {() => void} */
    let dispose = () => {};
    /** @type {Record<string, () => Response>} */
    let routes;

    beforeEach(() => {
        vi.useFakeTimers();
        clearToasts();
        document.head.innerHTML = '<meta name="csrf-token" content="tok-csrf-abc">';
        document.body.innerHTML = `
    <ul>
        <li id="notification-bell">
            <a href="#" id="notification-bell-trigger"><span id="notification-badge" style="display:none">0</span></a>
            <div id="notification-dropdown" style="display:none"></div>
        </li>
    </ul>
    <div id="outside">fora</div>`;
        routes = {
            [UNREAD_URL]: () => json({ unread: 3 }),
            [RECENT_URL]: () => json({ unread: 3, items: [] }),
        };
        fetchMock = vi.fn((/** @type {string} */ requestUrl) => {
            const handler = routes[requestUrl.split('&id=')[0]] ?? routes[requestUrl];
            return Promise.resolve(handler ? handler() : json({}, 404));
        });
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        dispose();
        dispose = () => {};
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        clearToasts();
    });

    /**
     * @returns {Promise<void>}
     */
    async function start() {
        dispose = initNotificationBell();
        await flush();
    }

    describe('contador', () => {
        it('busca o contador na hora, pela rota gerada, e mostra o número', async () => {
            await start();

            expect(fetchMock).toHaveBeenCalledTimes(1);
            expect(fetchMock.mock.calls[0][0]).toBe(UNREAD_URL);
            expect(badge().textContent).toBe('3');
            expect(badge().style.display).not.toBe('none');
        });

        it('zero esconde o contador', async () => {
            routes[UNREAD_URL] = () => json({ unread: 0 });

            await start();

            expect(badge().style.display).toBe('none');
        });

        it.each([
            [99, '99'],
            [100, '99+'],
            [250, '99+'],
        ])('com %i não lidas mostra "%s"', async (unread, text) => {
            routes[UNREAD_URL] = () => json({ unread });

            await start();

            expect(badge().textContent).toBe(text);
        });

        it('consulta de novo a cada 60 s', async () => {
            await start();
            expect(POLL_INTERVAL).toBe(60000);

            routes[UNREAD_URL] = () => json({ unread: 8 });
            await vi.advanceTimersByTimeAsync(POLL_INTERVAL);

            expect(fetchMock).toHaveBeenCalledTimes(2);
            expect(badge().textContent).toBe('8');
        });

        it('sem o sino na página, não busca nada e não cria timer', async () => {
            document.body.innerHTML = '<div>sem sino</div>';

            await start();
            await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 2);

            expect(fetchMock).not.toHaveBeenCalled();
            expect(vi.getTimerCount()).toBe(0);
        });

        it('ao desligar, o timer e os eventos saem', async () => {
            await start();
            dispose();
            await vi.advanceTimersByTimeAsync(POLL_INTERVAL * 2);

            expect(fetchMock).toHaveBeenCalledTimes(1);
            expect(vi.getTimerCount()).toBe(0);
        });

        it('erro de rede não gera toast nem exceção sem tratamento', async () => {
            fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));

            await start();

            expect(document.querySelector('.t-toast')).toBeNull();
            expect(badge().style.display).toBe('none');
        });

        it('sessão expirada (401 com redirect) navega para o login e não mostra o contador', async () => {
            routes[UNREAD_URL] = () => json({ redirect: LOGIN_URL }, 401);
            const assign = vi.fn();
            vi.stubGlobal('location', { ...window.location, origin: window.location.origin, assign });

            await start();

            expect(assign).toHaveBeenCalledWith(LOGIN_URL);
            expect(badge().style.display).toBe('none');
            expect(document.querySelector('.t-toast')).toBeNull();
        });
    });

    describe('dropdown', () => {
        /** @type {Record<string, unknown>[]} */
        const ITEMS = [
            {
                id: 7,
                type: 'warning',
                title: 'Prazo do diário',
                body: 'Feche o diário até sexta',
                is_read: 0,
                created_at: '2026-12-01 10:00:00',
            },
            { id: 8, type: 'success', title: 'Boletim', body: 'Publicado', is_read: 1, created_at: '' },
        ];

        beforeEach(() => {
            routes[RECENT_URL] = () => json({ unread: 1, items: ITEMS });
        });

        it('o clique no sino abre com "Carregando...", busca os recentes e desenha a lista', async () => {
            await start();
            const trigger = /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger'));

            trigger.click();
            expect(dropdown().textContent).toContain('Carregando...');
            expect(dropdown().style.display).not.toBe('none');

            await flush();

            expect(fetchMock.mock.calls[1][0]).toBe(RECENT_URL);
            expect(dropdown().querySelectorAll('.notif-dropdown-item')).toHaveLength(2);
            expect(dropdown().querySelector('.notif-dropdown-header')?.textContent).toContain('1 não lida');
            expect(dropdown().querySelector('.notif-dropdown-footer a')?.getAttribute('href')).toBe(url(INBOX_INDEX));
            expect(badge().textContent).toBe('1');
        });

        it('só a não lida tem a classe --unread e o link "Marcar como lida"', async () => {
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();

            const [unread, read] = Array.from(dropdown().querySelectorAll('.notif-dropdown-item'));
            expect(unread.classList.contains('notif-dropdown-item--unread')).toBe(true);
            expect(unread.querySelector('.js-notif-mark-read')?.getAttribute('data-id')).toBe('7');
            expect(read.classList.contains('notif-dropdown-item--unread')).toBe(false);
            expect(read.querySelector('.js-notif-mark-read')).toBeNull();
        });

        it('a classe do item vem do tipo, e tipo desconhecido (ou "constructor") cai em info', async () => {
            routes[RECENT_URL] = () =>
                json({
                    unread: 0,
                    items: [
                        { id: 1, type: 'error', title: 'a', body: 'b', is_read: 1 },
                        { id: 2, type: 'qualquer', title: 'a', body: 'b', is_read: 1 },
                        { id: 3, type: 'constructor', title: 'a', body: 'b', is_read: 1 },
                        { id: 4, type: 'success', title: 'a', body: 'b', is_read: 1 },
                        { id: 5, type: 'warning', title: 'a', body: 'b', is_read: 1 },
                    ],
                });
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();

            const items = Array.from(dropdown().querySelectorAll('.notif-dropdown-item'));
            expect(items[0].classList.contains('notif-dropdown-item--error')).toBe(true);
            expect(items[1].classList.contains('notif-dropdown-item--info')).toBe(true);
            expect(items[2].classList.contains('notif-dropdown-item--info')).toBe(true);
            expect(items[3].classList.contains('notif-dropdown-item--success')).toBe(true);
            expect(items[4].classList.contains('notif-dropdown-item--warning')).toBe(true);
            // As cores saíram dos estilos inline: nenhum item carrega style.
            expect(dropdown().querySelector('[style]')).toBeNull();
        });

        it('lista vazia mostra "Nenhuma notificação"', async () => {
            routes[RECENT_URL] = () => json({ unread: 0, items: [] });
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();

            expect(dropdown().textContent).toContain('Nenhuma notificação');
            expect(dropdown().querySelector('.fa-bell-slash')).not.toBeNull();
        });

        it('escapa título, corpo e o id do data-id (o legado não escapava o id)', async () => {
            routes[RECENT_URL] = () =>
                json({
                    unread: 1,
                    items: [
                        {
                            id: '5" onmouseover="alert(1)',
                            type: 'info',
                            title: '<img src=x onerror=alert(1)>',
                            body: '<script>alert(2)</script> & "aspas"',
                            is_read: 0,
                            created_at: '',
                        },
                    ],
                });
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();

            expect(dropdown().querySelector('img')).toBeNull();
            expect(dropdown().querySelector('script')).toBeNull();
            expect(dropdown().querySelector('.notif-dropdown-item__title')?.textContent).toBe(
                '<img src=x onerror=alert(1)>',
            );
            expect(dropdown().querySelector('.notif-dropdown-item__body')?.textContent).toBe(
                '<script>alert(2)</script> & "aspas"',
            );
            const link = /** @type {HTMLElement} */ (dropdown().querySelector('.js-notif-mark-read'));
            expect(link.getAttribute('data-id')).toBe('5" onmouseover="alert(1)');
            expect(link.hasAttribute('onmouseover')).toBe(false);
        });

        it('clicar de novo no sino fecha; clicar fora fecha; clicar dentro do sino não fecha', async () => {
            await start();
            const trigger = /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger'));

            trigger.click();
            await flush();
            expect(dropdown().style.display).not.toBe('none');

            trigger.click();
            expect(dropdown().style.display).toBe('none');

            trigger.click();
            await flush();
            dropdown()
                .querySelector('.notif-dropdown-header')
                ?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            expect(dropdown().style.display).not.toBe('none');

            /** @type {HTMLElement} */ (document.querySelector('#outside')).click();
            expect(dropdown().style.display).toBe('none');
        });

        it('o clique no sino cancela a ação padrão do link (não pula para #)', async () => {
            await start();
            const event = new MouseEvent('click', { bubbles: true, cancelable: true });

            document.querySelector('#notification-bell-trigger')?.dispatchEvent(event);

            expect(event.defaultPrevented).toBe(true);
        });
    });

    describe('marcar como lida', () => {
        beforeEach(() => {
            routes[RECENT_URL] = () =>
                json({
                    unread: 1,
                    items: [{ id: 7, type: 'info', title: 'T', body: 'B', is_read: 0, created_at: '' }],
                });
            routes[MARK_READ_URL] = () => json({ ok: true });
        });

        it('faz POST com o id e o token CSRF, tira o destaque e o link, e atualiza o contador', async () => {
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();
            routes[UNREAD_URL] = () => json({ unread: 0 });

            /** @type {HTMLElement} */ (dropdown().querySelector('.js-notif-mark-read')).click();
            await flush();
            await flush();

            const call = fetchMock.mock.calls.find((args) => String(args[0]).includes('markRead'));
            expect(call?.[0]).toBe(`${MARK_READ_URL}&id=7`);
            expect(call?.[1].method).toBe('POST');
            expect(call?.[1].headers['X-CSRF-Token']).toBe('tok-csrf-abc');
            expect(dropdown().querySelector('.notif-dropdown-item--unread')).toBeNull();
            expect(dropdown().querySelector('.js-notif-mark-read')).toBeNull();
            expect(badge().style.display).toBe('none');
        });

        it('o clique no link cancela a ação padrão (não pula para #)', async () => {
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();
            const event = new MouseEvent('click', { bubbles: true, cancelable: true });

            dropdown().querySelector('.js-notif-mark-read')?.dispatchEvent(event);

            expect(event.defaultPrevented).toBe(true);
        });

        it('se o servidor recusar, o item continua como não lida e sem toast', async () => {
            routes[MARK_READ_URL] = () => json({ message: 'não' }, 500);
            await start();
            /** @type {HTMLElement} */ (document.querySelector('#notification-bell-trigger')).click();
            await flush();

            /** @type {HTMLElement} */ (dropdown().querySelector('.js-notif-mark-read')).click();
            await flush();
            await flush();

            expect(dropdown().querySelector('.notif-dropdown-item--unread')).not.toBeNull();
            expect(dropdown().querySelector('.js-notif-mark-read')).not.toBeNull();
            expect(document.querySelector('.t-toast')).toBeNull();
        });
    });
});

describe('components/notifications/bell.js: formatDate', () => {
    const NOW = new Date('2026-12-01T12:00:00');

    it.each([
        ['2026-12-01 11:59:30', 'agora'],
        ['2026-12-01 11:55:00', '5 min'],
        ['2026-12-01 09:00:00', '3h'],
        ['', ''],
    ])('%j vira "%s"', (value, expected) => {
        expect(formatDate(value, NOW)).toBe(expected);
    });

    it('com mais de um dia mostra a data em pt-BR', () => {
        expect(formatDate('2026-11-28 08:00:00', NOW)).toBe('28/11/2026');
    });
});

describe('components/notifications/bell.js: renderDropdown', () => {
    it('plural do cabeçalho: "1 não lida" e "2 não lidas"', () => {
        expect(renderDropdown({ unread: 1, items: [] })).toContain('1 não lida<');
        expect(renderDropdown({ unread: 2, items: [] })).toContain('2 não lidas<');
        expect(renderDropdown({ unread: 0, items: [] })).not.toContain('notif-dropdown-badge');
    });

    it('resposta sem a lista (ou com formato estranho) vira "Nenhuma notificação", sem lançar', () => {
        expect(renderDropdown({})).toContain('Nenhuma notificação');
        expect(renderDropdown(/** @type {never} */ ({ items: 'nada', unread: '<b>x</b>' }))).toContain(
            'Nenhuma notificação',
        );
    });
});
