import $ from 'jquery';
import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import * as bridge from './form-messages.js';
import { setBody } from './testing/dom.js';
import { createLegacyWindow, stubPlugins } from './testing/legacy-window.js';

// As mensagens e marcações de campo da ponte escrevem o MESMO DOM do `util.js` real (por isso não usam o
// `ui/form-errors.js`, que escreve outro markup): as ações rodam nas duas janelas e o HTML é comparado a cada passo.

const FIXTURE = `
<div id="grupo"><input id="nome" value=""><i id="ico" style="display: none"></i><span id="caixa" data-original-title="x"></span></div>
<div id="g2"><label id="lbl">Nome</label></div>
<div id="bloco"><label id="rotulo">Rotulo</label><div><select id="sel2"></select></div></div>
<div><input id="data" value=""></div>
<a id="abrir" href="#" url="/destino?x=1">abrir</a>
<span id="registrosSimilares"></span>
`;

/** @type {Awaited<ReturnType<typeof createLegacyWindow>>} */
let legacy;
/** @type {unknown[][]} */
const legacyMask = [];
/** @type {unknown[][]} */
const bridgeMask = [];

/**
 * @param {unknown[][]} log
 * @returns {Record<string, (this: JQuery, ...args: any[]) => unknown>}
 */
function maskRecorder(log) {
    return {
        mask: function (...args) {
            log.push(args);
            return this;
        },
    };
}

beforeAll(async () => {
    legacy = await createLegacyWindow({ html: FIXTURE, plugins: maskRecorder(legacyMask) });
    setBody(document, FIXTURE);
    stubPlugins($, maskRecorder(bridgeMask));
});

afterAll(() => {
    legacy.close();
});

/**
 * @param {string} name
 * @param {unknown[]} args
 * @returns {void}
 */
function runBoth(name, args) {
    legacy.window[name](...args);
    /** @type {(...a: unknown[]) => unknown} */ (/** @type {Record<string, any>} */ (bridge)[name])(...args);
}

/**
 * @returns {{ legacy: string, bridge: string }}
 */
function bodies() {
    return { legacy: legacy.window.document.body.innerHTML, bridge: document.body.innerHTML };
}

describe('legacy-bridge/form-messages: o mesmo DOM do util.js a cada ação', () => {
    /** @type {Array<[string, unknown[]]>} */
    const steps = [
        ['addError', ['#nome', 'Erro <b>html</b> & mais']],
        ['addError', ['#nome', 'segundo erro (troca o primeiro)']],
        ['addError', ['#nome', null]],
        ['errorNotification', ['#nome']],
        ['removeError', ['#nome', '#caixa', '#ico']],
        ['errorMessage', ['#nome', 'só a mensagem']],
        ['removeErrorMessage', ['#nome']],
        ['warningMessage', ['#nome', 'aviso, com vírgula, depois']],
        ['removeWarningMessage', ['#nome']],
        ['addWarning', ['#nome', 'atenção', '#caixa', '#ico']],
        ['warningNotification', ['#nome']],
        ['removeWarning', ['#nome', '#caixa', '#ico']],
        ['removeErrorNotification', ['#nome']],
        ['removeWarningNotification', ['#nome']],
        ['addRequired', ['#lbl']],
        ['addRequired', ['#lbl']],
        ['removeRequired', ['#lbl']],
        ['addRequiredSelect2', ['#sel2']],
        ['removeRequiredSelect2', ['#sel2']],
        ['removeError', ['#nome']],
        ['addError', ['#naoexiste', 'campo inexistente']],
        ['errorMessage', ['#nome', undefined]],
        ['errorMessage', ['#nome', 123]],
    ];

    it.each(steps)('%s(%j)', (name, args) => {
        runBoth(name, args);

        const { legacy: expected, bridge: actual } = bodies();
        expect(actual).toBe(expected);
    });

    it('a mensagem de erro é HTML, como no legado (os chamadores passam links), e vem depois de um <br>', () => {
        runBoth('errorMessage', ['#nome', 'ver <a href="#x">aqui</a>']);

        const span = /** @type {HTMLElement} */ (document.getElementById('nome_error'));
        expect(span.className).toBe('error');
        expect(span.innerHTML).toBe('<br>ver <a href="#x">aqui</a>');
        runBoth('removeErrorMessage', ['#nome']);
        expect(document.getElementById('nome_error')).toBeNull();
    });

    it('o aviso perde só a primeira vírgula e acerta a margem dos registros similares', () => {
        runBoth('warningMessage', ['#nome', 'a, b, c']);

        expect(document.getElementById('nome_warn')?.innerHTML).toBe('<br>a b, c');
        expect(document.getElementById('registrosSimilares')?.style.margin).toBe('5px 0px 0px 1px');
        runBoth('removeWarningMessage', ['#nome']);
    });
});

describe('legacy-bridge/form-messages: registerAndOpenTab', () => {
    it('abre o atributo url numa nova aba e cancela o clique, como o legado', () => {
        const legacyOpen = vi.fn();
        const bridgeOpen = vi.fn();
        legacy.window.open = legacyOpen;
        window.open = bridgeOpen;
        runBoth('registerAndOpenTab', ['#abrir']);

        const legacyEvent = new legacy.window.MouseEvent('click', { bubbles: true, cancelable: true });
        const bridgeEvent = new MouseEvent('click', { bubbles: true, cancelable: true });
        legacy.window.document.getElementById('abrir')?.dispatchEvent(legacyEvent);
        document.getElementById('abrir')?.dispatchEvent(bridgeEvent);

        expect(bridgeOpen.mock.calls).toEqual(legacyOpen.mock.calls);
        expect(bridgeOpen).toHaveBeenCalledWith('/destino?x=1');
        expect([bridgeEvent.defaultPrevented, legacyEvent.defaultPrevented]).toEqual([true, true]);
    });
});

describe('legacy-bridge/form-messages: initDateFieldMaskAndValidation', () => {
    it('aplica a máscara 00/00/0000 com o placeholder dd/mm/aaaa, como o legado', () => {
        runBoth('initDateFieldMaskAndValidation', ['#data']);

        expect(bridgeMask).toEqual(legacyMask);
        expect(bridgeMask[0]).toEqual(['00/00/0000', { placeholder: 'dd/mm/aaaa' }]);
    });

    it.each([
        ['vazio', ''],
        ['data certa', '15/03/1990'],
        ['dia e mês fora de faixa', '99/99/9999'],
        ['ano de 2 dígitos (fora de 1900 até hoje)', '15/03/20'],
        ['ano no futuro', '15/03/2999'],
        ['sem barras', '12345678'],
    ])('ao sair do campo com %s: o mesmo erro (ou nenhum) do legado', (_name, value) => {
        const legacyInput = /** @type {HTMLInputElement} */ (legacy.window.document.getElementById('data'));
        const bridgeInput = /** @type {HTMLInputElement} */ (document.getElementById('data'));
        legacyInput.value = value;
        bridgeInput.value = value;

        legacy.window.jQuery(legacyInput).trigger('focusout');
        $(bridgeInput).trigger('focusout');

        const { legacy: expected, bridge: actual } = bodies();
        expect(actual).toBe(expected);
    });
});
