// DataTables (plugin clássico em window.jQuery; o `themes/default/js/datatables.min.js` é a 1.13.2).
//
// Porta, sem mudar a lógica, o `pipeline` e o `clearPipeline()` de `js/datatables/init.js` (≈L9–L120) e os padrões de
// configuração das tabelas `.js-tag-table`. NÃO porta a escolha de colunas pela URL da página, a URL de alunos escrita à
// mão no `init.js` (≈L166), os placeholders por rota nem o carregamento do dicionário por script (≈L131): isso é da
// migração de cada página (R4 em diante). Nada é inicializado ao importar.
import $ from 'jquery';
import { getDatatableLanguage } from './datatable-language.js';

/**
 * @typedef {object} PipelineOptions
 * @property {number} [pages] quantas páginas guardar em cache (padrão 5)
 * @property {string} url URL do servidor: vem SEMPRE do chamador, nunca é escrita aqui
 * @property {((request: DataTablesRequest) => Record<string, unknown> | void) | Record<string, unknown> | null} [data] parâmetros extras (função ou objeto), como o `ajax.data` do DataTables
 * @property {string} [method] método HTTP (padrão GET)
 */

/**
 * É um objeto simples (literal ou sem protótipo)? Substitui o `$.isPlainObject`, que o jQuery 3.4 depreciou.
 *
 * @param {unknown} value
 * @returns {value is Record<string, unknown>}
 */
function isPlainObject(value) {
    if (value === null || typeof value !== 'object') {
        return false;
    }
    const prototype = Object.getPrototypeOf(value);

    return prototype === null || prototype === Object.prototype;
}

/**
 * Função `ajax` do DataTables em modo servidor com cache de páginas ("pipelining"): pede ao servidor `pages` páginas de
 * uma vez e responde as seguintes do cache, até a ordenação, as colunas ou a busca mudarem (ou o cache ser limpo).
 *
 * Porte fiel de `$.fn.dataTable.pipeline` do `js/datatables/init.js`, com uma diferença: o legado atribuía `json`
 * sem declarar (global implícita) no ramo do cache; aqui é uma variável local, com o mesmo comportamento.
 *
 * @param {PipelineOptions} opts
 * @returns {DataTablesAjaxFunction}
 */
export function pipeline(opts) {
    const conf = /** @type {{ pages: number, url: string, data: PipelineOptions['data'], method: string }} */ (
        $.extend(
            {
                pages: 5, // número de páginas em cache
                url: '', // URL do servidor
                data: null, // função ou objeto com parâmetros extras, como o `ajax.data` do DataTables
                method: 'GET', // método HTTP
            },
            opts,
        )
    );

    // Variáveis privadas do cache
    let cacheLower = -1;
    /** @type {number} */
    let cacheUpper = 0;
    /** @type {DataTablesRequest | null} */
    let cacheLastRequest = null;
    /** @type {{ data: unknown[], draw?: number } | null} */
    let cacheLastJson = null;

    return (request, drawCallback, settings) => {
        let ajax = false;
        let requestStart = request.start;
        const drawStart = request.start;
        const requestLength = request.length;
        const requestEnd = requestStart + requestLength;

        if (settings.clearCache) {
            // O `clearPipeline()` pediu para limpar o cache
            ajax = true;
            settings.clearCache = false;
        } else if (cacheLower < 0 || requestStart < cacheLower || requestEnd > cacheUpper) {
            // Fora dos dados em cache: precisa pedir ao servidor
            ajax = true;
        } else if (
            cacheLastRequest !== null &&
            (JSON.stringify(request.order) !== JSON.stringify(cacheLastRequest.order) ||
                JSON.stringify(request.columns) !== JSON.stringify(cacheLastRequest.columns) ||
                JSON.stringify(request.search) !== JSON.stringify(cacheLastRequest.search))
        ) {
            // Mudou a ordenação, as colunas ou a busca
            ajax = true;
        }

        // Guarda o pedido para comparar na próxima vez
        cacheLastRequest = $.extend(true, {}, request);

        if (ajax) {
            // Precisa de dados do servidor
            if (requestStart < cacheLower) {
                requestStart = requestStart - requestLength * (conf.pages - 1);

                if (requestStart < 0) {
                    requestStart = 0;
                }
            }

            cacheLower = requestStart;
            cacheUpper = requestStart + requestLength * conf.pages;

            request.start = requestStart;
            request.length = requestLength * conf.pages;

            // Mesmos `data` do DataTables
            if (typeof conf.data === 'function') {
                // Como função, recebe o pedido; se devolver um objeto, ele é somado ao pedido
                const extra = conf.data(request);
                if (extra) {
                    $.extend(request, extra);
                }
            } else if (isPlainObject(conf.data)) {
                // Como objeto, estende o pedido
                $.extend(request, conf.data);
            }

            return $.ajax({
                type: conf.method,
                url: conf.url,
                data: request,
                dataType: 'json',
                cache: false,
                beforeSend() {
                    $('.loading-datatable-search').show();
                },
                success(json) {
                    $('.loading-datatable-search').hide();
                    cacheLastJson = $.extend(true, {}, json);

                    if (cacheLower !== drawStart) {
                        json.data.splice(0, drawStart - cacheLower);
                    }
                    if (requestLength >= -1) {
                        json.data.splice(requestLength, json.data.length);
                    }

                    drawCallback(json);
                },
            });
        }

        const json = $.extend(true, {}, cacheLastJson);
        json.draw = request.draw; // atualiza o eco a cada resposta
        json.data.splice(0, requestStart - cacheLower);
        json.data.splice(requestLength, json.data.length);

        drawCallback(json);

        return undefined;
    };
}

/** As tabelas em cujo `Api` o `clearPipeline()` já foi registrado (o registro vale por instância do plugin). */
const registeredApis = new WeakSet();

/**
 * Registra o método `clearPipeline()` na API do DataTables: esvazia o cache do `pipeline` e força um pedido ao servidor
 * no próximo desenho (`tabela.clearPipeline().draw()`). Repetir a chamada não faz mal.
 *
 * @returns {void}
 */
export function registerClearPipeline() {
    if (typeof $.fn.dataTable !== 'function') {
        throw new Error(
            'DataTables não está na página. Carregue datatables.min.js antes de usar registerClearPipeline.',
        );
    }

    const api = $.fn.dataTable.Api;
    if (registeredApis.has(api)) {
        return;
    }
    registeredApis.add(api);

    api.register('clearPipeline()', function () {
        return this.iterator('table', (settings) => {
            settings.clearCache = true;
        });
    });
}

/**
 * Padrões das tabelas `.js-tag-table` do legado: dicionário pt-BR, responsiva e seleção por célula.
 *
 * @returns {DataTablesOptions}
 */
export function datatableDefaults() {
    return {
        language: getDatatableLanguage(),
        responsive: true,
        select: { items: 'cell' },
    };
}

/**
 * Inicializa o DataTables numa tabela, com os padrões do legado sobrepostos por `options`. Devolve `null` (sem tocar na
 * tabela) quando:
 * - a tabela já é um DataTable (classe `dataTable`) ou já foi inicializada aqui (classe `initialized`), como o
 *   `init.js` ≈L134;
 * - a tabela tem a linha `.empty` do CGridView: o DataTables não lê a linha vazia com `colspan`. (O legado pulava a
 *   página INTEIRA se qualquer tabela tivesse essa linha; aqui o pulo é por tabela.)
 *
 * @param {Element} table
 * @param {DataTablesOptions} [options]
 * @returns {DataTablesApi | null}
 */
export function initDataTable(table, options = {}) {
    if (typeof $.fn.DataTable !== 'function') {
        throw new Error('DataTables não está na página. Carregue datatables.min.js antes de usar initDataTable.');
    }

    const $table = $(table);
    if ($table.hasClass('dataTable') || $table.hasClass('initialized')) {
        return null;
    }
    if ($table.find('.empty').length > 0) {
        return null;
    }

    registerClearPipeline();
    const api = $table.DataTable({ ...datatableDefaults(), ...options });
    $table.addClass('initialized');

    return api;
}
