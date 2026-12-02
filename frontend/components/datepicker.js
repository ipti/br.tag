// Datepicker (bootstrap-datepicker 1.6, exposto como `$.fn.bsDatepicker`).
//
// O R2-FRONT-05 separou o bootstrap-datepicker do `$.fn.datepicker` do jQuery UI: o layout carrega
// `bootstrap-datepicker.min.js`, o pt-BR e `js/vendor/bootstrap-datepicker-noconflict.js`, que faz
// `$.fn.bsDatepicker = $.fn.datepicker.noConflict()`. Este módulo usa SÓ o `bsDatepicker`. Nada é inicializado ao
// importar.
import $ from 'jquery';

/**
 * Os padrões das chamadas do legado (alimentos, `js/admin/auditory.js`, `js/reports/ElectronicDiary/index.js` e o
 * calendário). Os seis primeiros são os do card; os quatro últimos (`keyboardNavigation`, `orientation`, `clearBtn` e
 * `maxViewMode`) também aparecem em TODAS essas chamadas, então ficam nos padrões para a tela migrada não repeti-los
 * (e não ganhar, sem querer, a navegação por teclado que nenhuma tela tem hoje). O intervalo do ano letivo
 * (`startDate`, `endDate`) e o `container`, para uso dentro de modal, entram por `overrides`.
 *
 * Diferença deliberada: `app/modules/foods/resources/components.js` (≈L205) escreve `locate: "pt-BR"` em vez de
 * `language`. O plugin ignora a opção errada e o calendário daquela tela abre em inglês; aqui a língua é sempre
 * `pt-BR`, então a tela de alimentos passa a abrir em português quando migrar para este módulo.
 *
 * @type {Readonly<BsDatepickerOptions>}
 */
export const DATEPICKER_DEFAULTS = Object.freeze({
    language: 'pt-BR',
    format: 'dd/mm/yyyy',
    autoclose: true,
    todayHighlight: true,
    allowInputToggle: true,
    disableTouchKeyboard: true,
    keyboardNavigation: false,
    orientation: 'bottom left',
    clearBtn: true,
    maxViewMode: 2,
});

/**
 * De quem são os dados que o campo guarda na chave `datepicker`? O jQuery UI grava o datepicker dele na MESMA chave que o
 * bootstrap-datepicker, com outro objeto, e o bootstrap-datepicker não inicializa um campo que já tem algo nela. Só a
 * instância do bootstrap-datepicker tem as opções `o` e o `picker`.
 *
 * @param {Element} el
 * @returns {'none' | 'bootstrap' | 'foreign'}
 */
function datepickerOwner(el) {
    const instance = /** @type {unknown} */ ($.data(el, 'datepicker'));
    if (instance === undefined) {
        return 'none';
    }

    return typeof instance === 'object' && instance !== null && 'o' in instance && 'picker' in instance
        ? 'bootstrap'
        : 'foreign';
}

/**
 * Inicializa o datepicker num campo. Não faz nada (e devolve `false`) se o campo já tem o bootstrap-datepicker, então
 * chamar duas vezes não duplica o plugin; se o campo tem o datepicker do jQuery UI (mesma chave de dados), também devolve
 * `false`, mas avisa no console, porque aquele campo não vai ganhar o calendário do bootstrap-datepicker. Quem precisa dos
 * eventos (`changeDate`, `clearDate`) usa `$(el).on(...)` depois.
 *
 * @param {Element} el
 * @param {BsDatepickerOptions} [overrides] sobrepõe os padrões (inclusive `container`, para uso em modal)
 * @returns {boolean} `true` se inicializou agora
 */
export function initDatepicker(el, overrides = {}) {
    if (typeof $.fn.bsDatepicker !== 'function') {
        throw new Error(
            'bsDatepicker não está na página. Carregue bootstrap-datepicker.min.js, o pt-BR e ' +
                'js/vendor/bootstrap-datepicker-noconflict.js (R2-FRONT-05) antes de usar initDatepicker.',
        );
    }

    const owner = datepickerOwner(el);
    if (owner === 'foreign') {
        console.error(
            'O campo já tem o datepicker do jQuery UI (mesma chave de dados): o bootstrap-datepicker não foi iniciado.',
            el,
        );
    }
    if (owner !== 'none') {
        return false;
    }

    $(el).bsDatepicker({ ...DATEPICKER_DEFAULTS, ...overrides });

    return true;
}
