import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { INBOX_UNREADCOUNT, url } from '../routes/notifications.js';

describe('entries/app.js (carregada pela página)', () => {
    beforeEach(() => {
        vi.resetModules();
        document.head.innerHTML = '';
        document.body.innerHTML = `
            <button class="js-toggle-drawer">menu</button>
            <div class="js-drawer t-drawer--mobile-hidden"></div>
            <div class="menu-cover"></div>
            <a href="#" id="menu-electronic-diary-trigger">Diário</a>
            <ul id="menu-electronic-diary"></ul>
            <button id="print">Imprimir</button>
            <ul><li id="notification-bell"><a href="#" id="notification-bell-trigger"></a>
                <span id="notification-badge" style="display:none">0</span><div id="notification-dropdown"></div></li></ul>`;
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve(new Response(JSON.stringify({ unread: 2 })))),
        );
        vi.stubGlobal('print', vi.fn());
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    it('liga o drawer, os submenus, o botão de imprimir e o sino ao carregar, sem criar globais', async () => {
        const before = Object.keys(globalThis);

        await import('../entries/app.js');
        await new Promise((resolve) => {
            setTimeout(resolve, 0);
        });

        /** @type {HTMLElement} */ (document.querySelector('.js-toggle-drawer')).click();
        expect(document.querySelector('.js-drawer')?.classList.contains('t-drawer--mobile-hidden')).toBe(false);

        /** @type {HTMLElement} */ (document.querySelector('#menu-electronic-diary-trigger')).click();
        expect(document.querySelector('#menu-electronic-diary')?.classList.contains('active')).toBe(true);

        /** @type {HTMLElement} */ (document.querySelector('#print')).click();
        expect(window.print).toHaveBeenCalledTimes(1);

        expect(fetch).toHaveBeenCalledWith(url(INBOX_UNREADCOUNT), expect.anything());
        expect(Object.keys(globalThis).filter((key) => !before.includes(key))).toEqual([]);
    });
});
