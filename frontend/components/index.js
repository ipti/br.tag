// Componentes de interface (select2, máscara, datepicker e DataTable) para as páginas migradas.
//
// IMPORTAR ESTE MÓDULO NÃO INICIALIZA NADA. Os módulos de página legados (`common.js`, `js/datatables/init.js` e os
// `<script>` de cada tela) continuam rodando até a página ser migrada; um inicializador que disparasse sozinho
// causaria inicialização dupla (o select2 3 recria o campo com as opções da última chamada; ver `select2.js`).
import { registerInitializer } from '../core/page.js';
import { initTagTable } from './datatable.js';
import { initDatepicker } from './datepicker.js';
import { initMask } from './mask.js';
import { SELECT2_PRESETS, initSelect2 } from './select2.js';

export { DATEPICKER_DEFAULTS, initDatepicker } from './datepicker.js';
export { MASK_PRESETS, applyMask, initMask, isMaskPreset, phoneMaskBehavior } from './mask.js';
export { DEFAULT_SELECT2_MAJOR, SELECT2_PRESETS, buildSelect2Options, initSelect2 } from './select2.js';
export {
    PAGE_DEFAULTS_ID,
    TABLE_SPEC_ATTRIBUTE,
    buildTableOptions,
    datatableDefaults,
    decorateSearchBox,
    initAllTagTables,
    initDataTable,
    initTagTable,
    pipeline,
    readPageDefaults,
    readTableSpec,
    registerClearPipeline,
    themeImageUrl,
} from './datatable.js';
export { getDatatableLanguage } from './datatable-language.js';

/**
 * Seletores que `registerDefaultComponents` registra, para a página (e os testes) saberem o que o `initWithin` procura.
 */
export const DEFAULT_COMPONENT_SELECTORS = Object.freeze({
    mask: '[data-tag-mask]',
    datepicker: '.js-date',
    datatable: '.js-tag-table',
});

/**
 * Registra os inicializadores padrão no `registerInitializer` do `core/page.js`, para o `initWithin(raiz)` (que o
 * `onPage` chama sozinho, e que a página chama de novo nos trechos que carrega por AJAX) aplicar só dentro da raiz:
 *
 * - select2: um inicializador por preset, com os seletores do `common.js` (`.select-search-off`, `.select-search-on`,
 *   `.select-schools, .select-ComplementaryAT`, `.select-disciplines`, `.select-school`);
 * - máscara: `[data-tag-mask="cpf|cep|date|dateOptional|phone|civilRegister"]`;
 * - datepicker: `.js-date` (só o calendário; a máscara vai por `data-tag-mask` no mesmo campo);
 * - DataTable: `.js-tag-table`, pelo contrato `data-tag-table` e pelo padrão da página (`initTagTable`).
 *
 * **A página que chamar esta função precisa remover, no mesmo PR, o código legado equivalente** (o bloco do `common.js`
 * não pode ser removido por este card; a página migrada deixa de depender dele). Chamar duas vezes registra duas
 * vezes; guarde e use a função devolvida para desregistrar.
 *
 * @returns {() => void} desregistra tudo o que foi registrado
 */
export function registerDefaultComponents() {
    /** @type {Array<() => void>} */
    const unregister = [];

    for (const [preset, definition] of Object.entries(SELECT2_PRESETS)) {
        unregister.push(
            registerInitializer(definition.selector, (el) => {
                initSelect2(el, /** @type {keyof typeof SELECT2_PRESETS} */ (preset));
            }),
        );
    }
    unregister.push(registerInitializer(DEFAULT_COMPONENT_SELECTORS.mask, initMask));
    unregister.push(
        registerInitializer(DEFAULT_COMPONENT_SELECTORS.datepicker, (el) => {
            initDatepicker(el);
        }),
    );
    unregister.push(
        registerInitializer(DEFAULT_COMPONENT_SELECTORS.datatable, (el) => {
            initTagTable(el);
        }),
    );

    return () => {
        for (const off of unregister) {
            off();
        }
    };
}
