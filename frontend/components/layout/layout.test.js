import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { initDrawer } from './drawer.js';
import { initMenus } from './menus.js';
import { initPrint } from './print.js';

/** @type {Array<() => void>} */
let disposers = [];

/**
 * @param {() => void} dispose
 * @returns {void}
 */
function track(dispose) {
    disposers.push(dispose);
}

beforeEach(() => {
    document.body.innerHTML = '';
});

afterEach(() => {
    for (const dispose of disposers) {
        dispose();
    }
    disposers = [];
    vi.restoreAllMocks();
});

describe('components/layout/drawer.js', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <button class="js-toggle-drawer">menu</button>
            <div class="js-drawer t-drawer--mobile-hidden"></div>
            <div class="menu-cover"></div>`;
        track(initDrawer());
    });

    it('o botão alterna t-drawer--mobile-hidden no drawer e sidebar-cover na película', () => {
        const drawer = /** @type {HTMLElement} */ (document.querySelector('.js-drawer'));
        const cover = /** @type {HTMLElement} */ (document.querySelector('.menu-cover'));

        /** @type {HTMLElement} */ (document.querySelector('.js-toggle-drawer')).click();
        expect(drawer.classList.contains('t-drawer--mobile-hidden')).toBe(false);
        expect(cover.classList.contains('sidebar-cover')).toBe(true);

        /** @type {HTMLElement} */ (document.querySelector('.js-toggle-drawer')).click();
        expect(drawer.classList.contains('t-drawer--mobile-hidden')).toBe(true);
        expect(cover.classList.contains('sidebar-cover')).toBe(false);
    });

    it('clicar na própria película também alterna (fecha o drawer aberto)', () => {
        const drawer = /** @type {HTMLElement} */ (document.querySelector('.js-drawer'));
        const cover = /** @type {HTMLElement} */ (document.querySelector('.menu-cover'));

        /** @type {HTMLElement} */ (document.querySelector('.js-toggle-drawer')).click();
        expect(cover.classList.contains('sidebar-cover')).toBe(true);

        cover.click();
        expect(drawer.classList.contains('t-drawer--mobile-hidden')).toBe(true);
        expect(cover.classList.contains('sidebar-cover')).toBe(false);
    });

    it('funciona com o botão criado depois (evento delegado)', () => {
        const late = document.createElement('button');
        late.className = 'js-toggle-drawer';
        document.body.appendChild(late);

        late.click();

        expect(document.querySelector('.js-drawer')?.classList.contains('t-drawer--mobile-hidden')).toBe(false);
    });

    it('depois de desligado, o clique não faz mais nada', () => {
        disposers.pop()?.();

        /** @type {HTMLElement} */ (document.querySelector('.js-toggle-drawer')).click();

        expect(document.querySelector('.js-drawer')?.classList.contains('t-drawer--mobile-hidden')).toBe(true);
    });
});

describe('components/layout/menus.js', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <a href="#" id="menu-electronic-diary-trigger">Diário</a>
            <ul id="menu-electronic-diary"></ul>
            <a href="#" class="toggle-menu-js">Integrações</a>
            <ul id="menu-integrations"></ul>`;
        track(initMenus());
    });

    it('o gatilho do diário eletrônico alterna active só no submenu do diário', () => {
        const trigger = /** @type {HTMLElement} */ (document.querySelector('#menu-electronic-diary-trigger'));

        trigger.click();
        expect(document.querySelector('#menu-electronic-diary')?.classList.contains('active')).toBe(true);
        expect(document.querySelector('#menu-integrations')?.classList.contains('active')).toBe(false);

        trigger.click();
        expect(document.querySelector('#menu-electronic-diary')?.classList.contains('active')).toBe(false);
    });

    it('o gatilho das integrações alterna active só no submenu das integrações', () => {
        /** @type {HTMLElement} */ (document.querySelector('.toggle-menu-js')).click();

        expect(document.querySelector('#menu-integrations')?.classList.contains('active')).toBe(true);
        expect(document.querySelector('#menu-electronic-diary')?.classList.contains('active')).toBe(false);
    });

    it('não cancela a ação padrão do clique, como o legado', () => {
        const event = new MouseEvent('click', { bubbles: true, cancelable: true });

        document.querySelector('.toggle-menu-js')?.dispatchEvent(event);

        expect(event.defaultPrevented).toBe(false);
    });
});

describe('components/layout/print.js', () => {
    /** @type {ReturnType<typeof vi.fn>} */
    let print;

    beforeEach(() => {
        print = vi.fn();
        vi.stubGlobal('print', print);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('o clique em #print chama window.print()', () => {
        document.body.innerHTML = '<button id="print">Imprimir</button>';
        track(initPrint());

        /** @type {HTMLElement} */ (document.querySelector('#print')).click();

        expect(print).toHaveBeenCalledTimes(1);
    });

    it('preserva o legado: liga só o #print que já existe e só o primeiro de ids repetidos', () => {
        document.body.innerHTML = '<button id="print">A</button><button id="print">B</button>';
        track(initPrint());
        const [first, second] = /** @type {NodeListOf<HTMLElement>} */ (document.querySelectorAll('[id="print"]'));

        second.click();
        expect(print).not.toHaveBeenCalled();

        first.click();
        expect(print).toHaveBeenCalledTimes(1);

        const late = document.createElement('button');
        late.id = 'print-late';
        document.body.appendChild(late);
        late.click();
        expect(print).toHaveBeenCalledTimes(1);
    });

    it('sem #print na página, não faz nada', () => {
        document.body.innerHTML = '';

        expect(() => track(initPrint())).not.toThrow();
        expect(print).not.toHaveBeenCalled();
    });
});
