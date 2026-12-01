// Inicializador do select2 (plugin clássico pendurado em window.jQuery, versão 3.4.5 hoje).
//
// Concentra a configuração que `themes/default/js/common.js` repete (≈L152–L176) e que 43 arquivos replicam à mão. NADA
// é inicializado ao importar este módulo: a página chama `initSelect2` (ou `registerDefaultComponents`, em `index.js`) e
// remove o código legado equivalente no mesmo PR.
//
// Iniciar duas vezes: o select2 3.4.5 NÃO quebra, ele destrói o select2 anterior do elemento e recria com as opções da
// última chamada (a última vence; `select2.js` ≈L664). O `initSelect2` faz o contrário de propósito: se o elemento já
// tem select2, não toca nele (a primeira vence). Por isso, enquanto o `common.js` e o módulo rodarem na mesma página, o
// resultado depende da ordem e o campo pode ficar com as opções do legado; a página migrada tira o bloco legado.
// Aviso: `themes/default/views/layouts/reports.php` (≈L90–L96) repete o mesmo bloco do `common.js`.
import $ from 'jquery';

/**
 * Nomes dos presets. Cada um reproduz uma chamada do `common.js`.
 *
 * @typedef {'searchOff' | 'searchOn' | 'schools' | 'disciplines' | 'school'} Select2Preset
 */

/**
 * Versão principal do plugin. A opção de seleção máxima se chama `maximumSelectionSize` na 3 e
 * `maximumSelectionLength` na 4: o plano B da F6 (trocar para a 4.0.13) mexe só neste mapa.
 *
 * @typedef {3 | 4} Select2Major
 */

/** @type {Readonly<Record<Select2Major, { maxSelection: 'maximumSelectionSize' | 'maximumSelectionLength' }>>} */
const OPTION_NAMES = Object.freeze({
    3: { maxSelection: 'maximumSelectionSize' },
    4: { maxSelection: 'maximumSelectionLength' },
});

/** Versão do select2 em uso hoje (3.4.5). */
export const DEFAULT_SELECT2_MAJOR = 3;

/**
 * @typedef {object} Select2PresetDefinition
 * @property {string} selector seletor CSS que o legado usa para esse preset
 * @property {Select2Options} options opções do plugin, com os nomes da 3.x
 * @property {number} [maxSelection] seleção máxima (o nome da opção depende da versão do plugin)
 */

/**
 * Os presets. `selector` é o que o `common.js` seleciona hoje; as opções são exatamente as do legado.
 *
 * @type {Readonly<Record<Select2Preset, Select2PresetDefinition>>}
 */
export const SELECT2_PRESETS = Object.freeze({
    searchOff: {
        selector: '.select-search-off',
        options: { width: 'resolve', minimumResultsForSearch: -1 },
    },
    searchOn: {
        selector: '.select-search-on',
        options: { width: 'resolve' },
    },
    schools: {
        selector: '.select-schools, .select-ComplementaryAT',
        options: { width: 'resolve' },
        maxSelection: 6,
    },
    disciplines: {
        selector: '.select-disciplines',
        options: { width: 'resolve' },
        maxSelection: 13,
    },
    school: {
        selector: '.select-school',
        options: { dropdownCssClass: 'school-dropdown' },
    },
});

/**
 * As opções do plugin para um preset, com o nome certo para a versão do select2.
 *
 * @param {Select2Preset} preset
 * @param {Select2Major} [major]
 * @returns {Select2Options}
 */
export function buildSelect2Options(preset, major = DEFAULT_SELECT2_MAJOR) {
    const definition = SELECT2_PRESETS[preset];
    const options = { ...definition.options };
    if (definition.maxSelection !== undefined) {
        options[OPTION_NAMES[major].maxSelection] = definition.maxSelection;
    }

    return options;
}

/**
 * O select2 3 copia as classes do `<select>` para o container que cria (`div#s2id_*`). Esse container casa com o mesmo
 * seletor de classe e, se entrar na seleção, o `.select2()` lança "query function not defined" e interrompe os campos
 * seguintes (o `common.js` documenta o caso). O filtro é pelo id, e não pela classe `.select2-container`: várias views
 * põem essa classe no próprio `<select>`.
 *
 * @param {Element} el
 * @returns {boolean}
 */
function isSelect2Container(el) {
    return el.tagName === 'DIV' && el.id.startsWith('s2id_');
}

/**
 * Inicializa o select2 num elemento, com as opções de um preset. Não faz nada (e devolve `false`) se o elemento é o
 * container que o próprio select2 criou ou se já foi inicializado, então chamar duas vezes não recria o plugin (a
 * primeira chamada vence; o select2 3 sozinho faria a última vencer, ver o cabeçalho).
 *
 * @param {Element} el
 * @param {Select2Preset} preset
 * @param {{ major?: Select2Major }} [config]
 * @returns {boolean} `true` se inicializou agora
 */
export function initSelect2(el, preset, config = {}) {
    if (typeof $.fn.select2 !== 'function') {
        throw new Error('select2 não está na página. Carregue select2.js (script clássico) antes de usar initSelect2.');
    }
    if (isSelect2Container(el)) {
        return false;
    }

    const $el = $(el);
    if ($.data(el, 'select2') !== undefined) {
        return false;
    }

    $el.select2(buildSelect2Options(preset, config.major));

    return true;
}
