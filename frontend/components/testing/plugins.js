// Carrega no jsdom os plugins REAIS que o `fullmenu.php` carrega (select2 3.4.5, jquery.mask, bootstrap-datepicker e
// DataTables), como `<script>` clássicos: o texto de cada arquivo é lido com `?raw` e avaliado no escopo global, e os
// plugins se penduram em `window.jQuery`. O jsdom roda os quatro (conferido), então os testes dos componentes não
// precisam de dublê.
import $ from 'jquery';
import select2Source from '../../../themes/default/js/select2.js?raw';
import select2LocaleSource from '../../../themes/default/js/select2-locale-pt-BR.js?raw';
import maskSource from '../../../themes/default/js/jquery/jquery.mask.min.js?raw';
import datepickerSource from '../../../themes/default/js/bootstrap-datepicker.min.js?raw';
import datepickerLocaleSource from '../../../themes/default/js/bootstrap-datepicker.pt-BR.min.js?raw';
import datatablesSource from '../../../themes/default/js/datatables.min.js?raw';

/** @type {boolean} */
let loaded = false;

/**
 * Avalia os plugins uma vez por arquivo de teste (a página também os carrega uma vez só).
 *
 * @returns {void}
 */
export function loadPlugins() {
    if (loaded) {
        return;
    }
    loaded = true;

    for (const source of [
        select2Source,
        select2LocaleSource,
        maskSource,
        datepickerSource,
        datepickerLocaleSource,
        datatablesSource,
    ]) {
        window.eval(source);
    }

    // O que `js/vendor/bootstrap-datepicker-noconflict.js` faz na página (R2-FRONT-05).
    $.fn.bsDatepicker = /** @type {any} */ ($.fn).datepicker.noConflict();
}
