// Datepicker (bootstrap-datepicker 1.6, exposto como `$.fn.bsDatepicker`).
//
// O R2-FRONT-05 separou o bootstrap-datepicker do `$.fn.datepicker` do jQuery UI: o layout carrega
// `bootstrap-datepicker.min.js`, o pt-BR e `js/vendor/bootstrap-datepicker-noconflict.js`, que faz
// `$.fn.bsDatepicker = $.fn.datepicker.noConflict()`. Este módulo usa SÓ o `bsDatepicker`. Nada é inicializado ao
// importar.
import $ from 'jquery';

/**
 * Os padrões que as chamadas do legado repetem (foods, `js/admin/auditory.js`, `js/reports/ElectronicDiary/index.js`,
 * calendário). Opções específicas (`startDate`, `endDate`, `orientation`, `clearBtn`, `maxViewMode`, `container` para
 * uso dentro de modal...) entram por `overrides`.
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
});

/**
 * Inicializa o datepicker num campo. Não faz nada (e devolve `false`) se o campo já tem datepicker, então chamar duas
 * vezes não duplica o plugin. Quem precisa dos eventos (`changeDate`, `clearDate`) usa `$(el).on(...)` depois.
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

    const $el = $(el);
    if ($.data(el, 'datepicker') !== undefined) {
        return false;
    }

    $el.bsDatepicker({ ...DATEPICKER_DEFAULTS, ...overrides });

    return true;
}
