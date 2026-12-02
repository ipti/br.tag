import { afterAll, afterEach, beforeAll, describe, expect, it } from 'vitest';
import { enterKeyGuard, installEnterGuard, shouldBlockEnter } from './enter-key.js';
import { setBody } from './testing/dom.js';
import { createLegacyWindow } from './testing/legacy-window.js';

const PAGE = `
<form id="form">
  <input id="texto" type="text">
  <input id="senha" type="password">
  <input id="numero" type="number">
  <input id="caixa" type="checkbox">
  <input id="envia" type="submit" value="ok">
  <input id="botao" type="button" value="b">
  <input id="arquivo" type="file">
  <textarea id="area"></textarea>
  <select id="lista"><option>1</option></select>
  <button id="btn" type="button">x</button>
  <a id="link" href="#">l</a>
  <div id="editavel" contenteditable="true">x</div>
</form>
<input id="fora" type="text">
`;

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;

beforeAll(async () => {
    legacy = await createLegacyWindow({ html: PAGE });
    installEnterGuard();
});

afterAll(() => {
    legacy.close();
});

afterEach(() => {
    document.body.innerHTML = '';
});

/**
 * @param {Document} doc
 * @param {string} id
 * @param {string} [key]
 * @returns {boolean} o evento foi cancelado?
 */
function press(doc, id, key = 'Enter') {
    const el = /** @type {Element} */ (doc.getElementById(id));
    const view = /** @type {any} */ (doc.defaultView);
    const event = new view.KeyboardEvent('keypress', {
        key,
        keyCode: key === 'Enter' ? 13 : 0,
        bubbles: true,
        cancelable: true,
    });
    el.dispatchEvent(event);

    return event.defaultPrevented;
}

describe('legacy-bridge/enter-key: regra do produto (R3-FRONT-04)', () => {
    /** @type {Array<[string, boolean, boolean]>} id, o legado cancelava, a ponte cancela */
    const table = [
        ['texto', true, true],
        ['senha', true, true],
        ['numero', true, true],
        ['caixa', true, true],
        ['fora', true, false],
        ['area', true, false],
        ['lista', true, false],
        ['btn', true, false],
        ['link', true, false],
        ['envia', true, false],
        ['botao', true, false],
        ['arquivo', true, false],
        ['editavel', true, false],
    ];

    it.each(table)('%s: o legado cancelava (%s) e a ponte cancela (%s)', (id, legacyBlocked, bridgeBlocked) => {
        setBody(document, PAGE);

        expect(press(legacy.window.document, id), 'legado (common.js real)').toBe(legacyBlocked);
        expect(press(document, id), 'ponte').toBe(bridgeBlocked);
    });

    it('só <input> de formulário é cancelado: textarea, botões, links e contenteditable passam a funcionar', () => {
        setBody(document, PAGE);

        for (const id of ['area', 'btn', 'link', 'editavel', 'envia', 'botao', 'arquivo', 'lista', 'fora']) {
            expect(press(document, id), id).toBe(false);
        }
        for (const id of ['texto', 'senha', 'numero', 'caixa']) {
            expect(press(document, id), id).toBe(true);
        }
    });

    it('outras teclas nunca são canceladas', () => {
        setBody(document, PAGE);

        for (const key of ['a', 'Tab', ' ', 'Escape']) {
            expect(press(document, 'texto', key), key).toBe(false);
        }
    });

    it('vale também para um campo criado depois do carregamento (o legado também cancelava: o evento sobe por html e body)', () => {
        setBody(document, PAGE);
        const late = document.createElement('input');
        late.id = 'tardio';
        /** @type {HTMLFormElement} */ (document.getElementById('form')).appendChild(late);
        const legacyLate = legacy.window.document.createElement('input');
        legacyLate.id = 'tardio';
        legacy.window.document.getElementById('form')?.appendChild(legacyLate);

        expect(press(legacy.window.document, 'tardio'), 'legado').toBe(true);
        expect(press(document, 'tardio'), 'ponte').toBe(true);
    });

    it('shouldBlockEnter recusa alvos que não são elementos', () => {
        expect(shouldBlockEnter(null)).toBe(false);
        expect(shouldBlockEnter(window)).toBe(false);
        expect(shouldBlockEnter(document)).toBe(false);
    });

    it('enterKeyGuard cancela o evento de ENTER num input de formulário (chamado direto)', () => {
        setBody(document, PAGE);
        const input = /** @type {HTMLInputElement} */ (document.getElementById('texto'));
        const event = new KeyboardEvent('keypress', { key: 'Enter', cancelable: true });
        Object.defineProperty(event, 'target', { value: input });

        enterKeyGuard(event);

        expect(event.defaultPrevented).toBe(true);
    });
});
