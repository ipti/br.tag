// DataTables (plugin clássico em window.jQuery; o `themes/default/js/datatables.min.js` é a 1.13.2).
//
// Porta, sem mudar a lógica, o `pipeline` e o `clearPipeline()` de `js/datatables/init.js` (≈L9–L120) e os padrões de
// configuração das tabelas `.js-tag-table`. O comportamento de cada tabela NÃO vem da URL da página: vem do atributo
// `data-tag-table` (contrato abaixo), emitido pelo `DataTableGridView` ou escrito na view. Nada é inicializado ao
// importar.
//
// A página traz o padrão da rota num `<script type="application/json" id="tag-table-defaults">` (o layout o emite com
// `TFrontend::tableDefaultsScript()`, calculado por `Tag\Shared\Frontend\DataTable\TableDefaults`); o `data-tag-table`
// de uma tabela sobrepõe, chave a chave, esse padrão.
//
// Contrato `data-tag-table` (JSON na `<table>` ou no contêiner mais próximo, como a `div.grid-view` do CGridView):
//   actionColumns        colunas de ação (índices). Desktop: não ordenáveis. Padrão: a última coluna.
//   nonOrderableColumns  colunas não ordenáveis no desktop, quando diferem das de ação (a tabela de alunos).
//   searchPlaceholder    texto do campo de busca.
//   serverSide + ajax    paginação no servidor com cache de páginas: `ajax.url` (obrigatória), `ajax.method` (GET) e
//                        `ajax.pages` (5). O servidor recebe `page`, `perPage` e `search.value` além do pedido padrão.
//   loadingIndicator     põe o indicador de carregamento na caixa de busca (padrão: o valor de `serverSide`).
//   ordering             `false` desliga a ordenação.
//   filterRow            `true`: se o `thead` tem mais de uma linha (filtros do CGridView), ordena pela primeira,
//                        liga a busca e a paginação.
//   assets               `searchIcon` e `loadingIcon` (URLs); sem eles, vêm da pasta de imagens do tema.
//   tables               só no padrão da página: `{ "<seletor CSS>": { ...contrato } }`, somado ao padrão nas tabelas que
//                        o seletor casa (o estoque tem duas tabelas com textos de busca diferentes, sem editar a view).
// Sem contrato nem padrão da página vale o padrão do componente: última coluna de ações, responsiva, pt-BR.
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

/** Nome do atributo do contrato (ver o cabeçalho deste arquivo). */
export const TABLE_SPEC_ATTRIBUTE = 'data-tag-table';

/** Largura (px) até a qual a tela conta como celular: as colunas que não são a primeira viram linha filha. */
const MOBILE_MAX_WIDTH = 768;

/**
 * @typedef {object} TableAjaxSpec
 * @property {string} url URL do servidor (obrigatória)
 * @property {string} [method] método HTTP (padrão GET)
 * @property {number} [pages] páginas em cache (padrão 5)
 */

/**
 * @typedef {object} TableSpec
 * @property {number[]} [actionColumns] colunas de ação; padrão: a última
 * @property {number[]} [nonOrderableColumns] colunas não ordenáveis no desktop, quando diferem das de ação
 * @property {string} [searchPlaceholder] texto do campo de busca
 * @property {boolean} [serverSide] paginação no servidor (exige `ajax`)
 * @property {TableAjaxSpec} [ajax] de onde o servidor devolve as páginas
 * @property {boolean} [loadingIndicator] põe o indicador de carregamento na caixa de busca (padrão: o de `serverSide`)
 * @property {boolean} [ordering] `false` desliga a ordenação
 * @property {boolean} [filterRow] ativa o tratamento da linha de filtros do CGridView
 * @property {{ searchIcon?: string, loadingIcon?: string }} [assets] URLs das imagens da casca do filtro
 * @property {Record<string, TableSpec>} [tables] só no padrão da página: contratos por seletor CSS, somados ao padrão
 *   nas tabelas que o casam (o atributo da própria tabela ainda vem por cima)
 */

/**
 * @typedef {object} TableEnvironment
 * @property {boolean} [isMobile] força o modo celular (padrão: `window.innerWidth <= 768`)
 */

/** Id do `<script type="application/json">` com o padrão da página (`TFrontend::tableDefaultsScript()`, no layout). */
export const PAGE_DEFAULTS_ID = 'tag-table-defaults';

/**
 * Lê um contrato JSON (de um atributo ou do script do layout).
 *
 * @param {string} raw o texto JSON
 * @param {string} origin de onde veio, para a mensagem de erro
 * @returns {TableSpec}
 * @throws {Error} quando não é um JSON de objeto
 */
function parseSpec(raw, origin) {
    /** @type {unknown} */
    let parsed;
    try {
        parsed = JSON.parse(raw);
    } catch {
        throw new Error(`${origin} não é um JSON válido: ${raw}`);
    }
    if (!isPlainObject(parsed)) {
        throw new Error(`${origin} deve ser um objeto JSON: ${raw}`);
    }

    return /** @type {TableSpec} */ (parsed);
}

/**
 * O padrão da página: o contrato que o layout emite para a rota atual (colunas de ação, texto da busca, modo servidor
 * de alunos, estoque...), válido para as tabelas sem contrato próprio. Sem o script no DOM, devolve `{}`.
 *
 * @returns {TableSpec}
 */
export function readPageDefaults() {
    const script = document.getElementById(PAGE_DEFAULTS_ID);
    if (!script) {
        return {};
    }

    return parseSpec(script.textContent ?? '', `O script #${PAGE_DEFAULTS_ID}`);
}

/**
 * Lê o contrato da tabela: o padrão da página com o `data-tag-table` da tabela (ou do contêiner mais próximo que o
 * tenha) por cima, chave a chave (o `assets` também é somado). Sem nenhum dos dois, devolve `{}` (o comportamento
 * padrão).
 *
 * @param {Element} table
 * @returns {TableSpec}
 * @throws {Error} quando o atributo ou o script da página não é um JSON de objeto
 */
export function readTableSpec(table) {
    const { tables: bySelector, ...defaults } = readPageDefaults();

    // Padrão da página, depois os contratos por seletor que a tabela casa (o estoque: um texto de busca por contêiner)
    let spec = /** @type {TableSpec} */ (defaults);
    for (const [selector, override] of Object.entries(bySelector ?? {})) {
        if ($(table).is(selector)) {
            spec = mergeSpecs(spec, override);
        }
    }

    const holder = $(table).closest(`[${TABLE_SPEC_ATTRIBUTE}]`)[0];
    if (!holder) {
        return spec;
    }

    return mergeSpecs(
        spec,
        parseSpec(holder.getAttribute(TABLE_SPEC_ATTRIBUTE) ?? '', `O atributo ${TABLE_SPEC_ATTRIBUTE}`),
    );
}

/**
 * Soma dois contratos, o segundo por cima, chave a chave (o `assets` também é somado).
 *
 * @param {TableSpec} base
 * @param {TableSpec} over
 * @returns {TableSpec}
 */
function mergeSpecs(base, over) {
    const merged = { ...base, ...over };
    if (base.assets || over.assets) {
        merged.assets = { ...base.assets, ...over.assets };
    }

    return merged;
}

/**
 * Lista de índices de coluna válida (inteiros >= 0), ou `undefined` quando o valor não é uma lista assim.
 *
 * @param {unknown} value
 * @returns {number[] | undefined}
 */
function toColumnIndexes(value) {
    if (!Array.isArray(value) || !value.every((item) => Number.isInteger(item) && item >= 0)) {
        return undefined;
    }

    return /** @type {number[]} */ (value);
}

/**
 * Parâmetros que o servidor de alunos espera além do pedido padrão do DataTables: página (1 em diante), tamanho da
 * página e o texto da busca. Lê o campo `input[type="search"]` da página, como o legado.
 *
 * @param {DataTablesRequest} request
 * @returns {DataTablesRequest}
 */
function addPagedParameters(request) {
    request.page = Math.trunc(request.start / request.length) + 1;
    request.perPage = request.length;
    request.search = { value: $('input[type="search"]').val() };

    return request;
}

/**
 * Monta as opções do DataTables de uma tabela a partir do contrato. Não consulta a URL da página.
 *
 * @param {Element} table
 * @param {TableSpec} [spec] contrato (padrão: o lido da tabela)
 * @param {TableEnvironment} [environment]
 * @returns {DataTablesOptions} para sobrepor a `datatableDefaults()`
 */
export function buildTableOptions(table, spec = readTableSpec(table), environment = {}) {
    const $table = $(table);
    const numColumns = $table.find('th').length;
    const lastColumn = Math.max(numColumns - 1, 0);
    const isMobile = environment.isMobile ?? window.innerWidth <= MOBILE_MAX_WIDTH;

    // Índices 1..n-1: no celular só a primeira coluna fica à vista, as outras viram linha filha (classe `none`).
    const mobileColumns = Array.from({ length: lastColumn }, (_, index) => index + 1);

    let actionColumns = toColumnIndexes(spec.actionColumns) ?? [lastColumn];
    // Contrato apontando para uma coluna que não existe: cai na última
    if (actionColumns.length > 0 && actionColumns[0] >= numColumns) {
        actionColumns = [lastColumn];
    }
    const nonOrderable = toColumnIndexes(spec.nonOrderableColumns) ?? actionColumns;

    /** @type {DataTablesOptions} */
    const options = {
        columnDefs: [
            isMobile ? { className: 'none', targets: mobileColumns } : { orderable: false, targets: nonOrderable },
        ],
    };

    if (spec.ordering === false) {
        options.ordering = false;
    }

    if (spec.serverSide) {
        if (!spec.ajax?.url) {
            throw new Error(`${TABLE_SPEC_ATTRIBUTE}: serverSide exige ajax.url.`);
        }
        options.serverSide = true;
        options.searching = true;
        options.ajax = pipeline({
            url: spec.ajax.url,
            pages: spec.ajax.pages ?? 5,
            method: spec.ajax.method ?? 'GET',
            data: addPagedParameters,
        });
    }

    if (spec.filterRow && $table.find('thead tr').length > 1) {
        // Linha de filtros do CGridView: a ordenação usa a primeira linha do cabeçalho
        options.orderCellsTop = true;
        options.searching = true;
        options.paging = true;
    }

    return options;
}

/**
 * URL de uma imagem da pasta `img/` do tema, deduzida de onde o layout carrega o `datatablesptbr.js` (o único arquivo do
 * tema que o layout `fullmenu` sempre traz). `null` quando o script não está na página.
 *
 * @param {string} fileName por exemplo `search-icon.svg`
 * @returns {string | null}
 */
export function themeImageUrl(fileName) {
    const script = document.querySelector('script[src*="/js/datatablesptbr.js"]');
    const source = script?.getAttribute('src');
    if (!source) {
        return null;
    }

    return source.replace(/\/js\/datatablesptbr\.js.*$/, `/img/${fileName}`);
}

/** Marca a caixa de busca já decorada: a mesma caixa nunca recebe o ícone (nem o indicador) duas vezes. */
const DECORATED_ATTRIBUTE = 'data-tag-decorated';

/**
 * Casca de UMA caixa de busca (`.dataTables_filter`), uma vez só: placeholder, sem o texto da label original, ícone de
 * busca e, se pedido, o indicador de carregamento (`img.loading-datatable-search`, que o `pipeline` mostra e esconde)
 * com a caixa em `display:flex`.
 *
 * @param {HTMLElement} filter
 * @param {TableSpec} spec onde vêm o placeholder e as imagens
 * @param {boolean} withLoading põe o indicador de carregamento
 * @returns {void}
 */
function decorateFilter(filter, spec, withLoading) {
    if (filter.hasAttribute(DECORATED_ATTRIBUTE)) {
        return;
    }
    filter.setAttribute(DECORATED_ATTRIBUTE, '');

    if (spec.searchPlaceholder) {
        filter.querySelector('input[type="search"]')?.setAttribute('placeholder', spec.searchPlaceholder);
    }

    const label = filter.querySelector('label');
    if (label) {
        // Tira o texto "Pesquisar:" da label original (fica só o campo)
        for (const node of Array.from(label.childNodes)) {
            if (node.nodeType === Node.TEXT_NODE) {
                node.remove();
            }
        }

        const searchIcon = spec.assets?.searchIcon ?? themeImageUrl('search-icon.svg');
        if (searchIcon) {
            const icon = document.createElement('img');
            icon.src = searchIcon;
            label.insertBefore(icon, label.firstChild);
        }
    }

    if (withLoading) {
        const loadingIcon = spec.assets?.loadingIcon ?? themeImageUrl('loadingTag.gif');
        if (loadingIcon) {
            const loading = document.createElement('img');
            loading.className = 'loading-datatable-search';
            loading.src = loadingIcon;
            loading.alt = 'TAG Loading';
            loading.height = 30;
            loading.width = 30;
            loading.style.cssText = 'display:none; margin-top: 1.2%; height: 30px; width: 30px; padding: 4px';
            filter.style.display = 'flex';
            filter.insertBefore(loading, filter.firstChild);
        }
    }
}

/**
 * Casca do campo de busca de uma tabela já inicializada: placeholder, sem o texto da label original, ícone de busca e,
 * nas tabelas em modo servidor (ou com `loadingIndicator`), o indicador de carregamento. Chamar de novo na mesma tabela
 * não repete nada.
 *
 * @param {Element} table
 * @param {TableSpec} [spec] contrato (padrão: o lido da tabela)
 * @returns {void}
 */
export function decorateSearchBox(table, spec = readTableSpec(table)) {
    const filter = $(table).closest('.dataTables_wrapper').find('.dataTables_filter')[0];
    if (!filter) {
        return;
    }

    decorateFilter(filter, spec, spec.loadingIndicator ?? spec.serverSide ?? false);
}

/**
 * As caixas de busca de tabelas que OUTRO script inicializou (`courseplan`, `admin/auditory`...) numa página que tem
 * `.js-tag-table`: o legado as decorava junto com as suas (placeholder do padrão da página, sem o texto da label, com o
 * ícone). Só as ainda não decoradas, e sem o indicador de carregamento.
 *
 * @param {ParentNode} root
 * @returns {void}
 */
function decorateOtherSearchBoxes(root) {
    const defaults = readPageDefaults();
    const filters = /** @type {NodeListOf<HTMLElement>} */ (root.querySelectorAll('.dataTables_filter'));
    for (const filter of filters) {
        decorateFilter(filter, defaults, false);
    }
}

/**
 * Inicializa uma tabela `.js-tag-table` pelo contrato `data-tag-table`: opções, DataTables e casca do filtro. Devolve
 * `null` quando `initDataTable` pula a tabela (já inicializada ou com a linha `.empty`).
 *
 * @param {Element} table
 * @param {TableEnvironment} [environment]
 * @returns {DataTablesApi | null}
 */
export function initTagTable(table, environment = {}) {
    const spec = readTableSpec(table);
    const api = initDataTable(table, buildTableOptions(table, spec, environment));
    if (api) {
        decorateSearchBox(table, spec);
    }

    return api;
}

/**
 * Inicializa todas as `.js-tag-table` dentro de `root` (a página inteira por padrão) e decora as caixas de busca das
 * outras tabelas da página. É o que o `window.initDatatable` dos módulos legados e o `afterAjaxUpdate` do
 * `DataTableGridView` pedem; quem atribui o global é a ponte legada. Sem nenhuma `.js-tag-table` na raiz, não faz nada.
 *
 * Um contrato inválido numa tabela não impede as outras: todas são tentadas e o primeiro erro é lançado no fim.
 *
 * @param {ParentNode} [root]
 * @returns {void}
 * @throws {Error} o primeiro erro de contrato (JSON inválido, `serverSide` sem `ajax.url`)
 */
export function initAllTagTables(root = document) {
    const tables = root.querySelectorAll('.js-tag-table');
    if (tables.length === 0) {
        return;
    }

    /** @type {unknown[]} */
    const errors = [];
    for (const table of tables) {
        try {
            initTagTable(table);
        } catch (error) {
            errors.push(error);
        }
    }
    decorateOtherSearchBoxes(root);

    if (errors.length > 0) {
        throw errors[0];
    }
}
