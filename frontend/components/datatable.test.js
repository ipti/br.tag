import $ from 'jquery';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import legacyInitSource from '../../js/datatables/init.js?raw';
import { getDatatableLanguage } from './datatable-language.js';
import { datatableDefaults, initDataTable, pipeline, registerClearPipeline } from './datatable.js';
import datatableSource from './datatable.js?raw';
import { loadPlugins } from './testing/plugins.js';

beforeAll(() => {
    loadPlugins();
});

afterEach(() => {
    vi.restoreAllMocks();
    document.body.innerHTML = '';
});

/**
 * Uma tabela com `rows` linhas, dentro do `body`.
 *
 * @param {{ className?: string, rows?: number, empty?: boolean }} [config]
 * @returns {HTMLTableElement}
 */
function table({ className = 'js-tag-table', rows = 3, empty = false } = {}) {
    const element = document.createElement('table');
    element.className = className;

    const head = element.createTHead().insertRow();
    for (const title of ['Id', 'Nome']) {
        head.appendChild(document.createElement('th')).textContent = title;
    }

    const body = element.createTBody();
    if (empty) {
        const cell = body.insertRow().insertCell();
        cell.colSpan = 2;
        cell.className = 'empty';
        cell.textContent = 'Nenhum resultado';
    } else {
        for (let i = 1; i <= rows; i++) {
            const row = body.insertRow();
            row.insertCell().textContent = String(i);
            row.insertCell().textContent = `linha ${i}`;
        }
    }
    document.body.appendChild(element);

    return element;
}

/**
 * Espia o `$.fn.DataTable` e guarda uma CÓPIA das opções no momento da chamada: o DataTables completa o objeto que
 * recebe (acrescenta textos padrão ao `language`, por exemplo), então comparar a referência depois não serve.
 *
 * @returns {DataTablesOptions[]}
 */
function captureDataTableOptions() {
    const original = $.fn.DataTable;
    /** @type {DataTablesOptions[]} */
    const received = [];
    /**
     * @this {JQuery}
     * @param {DataTablesOptions | undefined} options
     * @returns {DataTablesApi}
     */
    const spy = function (options) {
        received.push(structuredClone(options ?? {}));

        return original.call(this, options);
    };
    vi.spyOn($.fn, 'DataTable').mockImplementation(spy);

    return received;
}

describe('components/datatable.js: configuração padrão', () => {
    it('são os padrões do js/datatables/init.js: dicionário pt-BR, responsiva e seleção por célula', () => {
        expect(legacyInitSource).toContain('language: getLanguagePtbr()');
        expect(legacyInitSource).toContain('responsive: true');
        expect(legacyInitSource).toContain("select: { items: 'cell' }");

        expect(datatableDefaults()).toEqual({
            language: getDatatableLanguage(),
            responsive: true,
            select: { items: 'cell' },
        });
    });

    it('cada chamada devolve um objeto novo (o DataTables pode alterar o que recebe)', () => {
        const first = datatableDefaults();
        /** @type {Record<string, unknown>} */ (first.language).search = 'alterado';

        expect(datatableDefaults().language?.search).toBe('Pesquisar');
    });
});

describe('components/datatable.js: initDataTable com o DataTables real', () => {
    it('inicializa a tabela, passa os padrões ao plugin e marca como initialized', () => {
        const received = captureDataTableOptions();
        const element = table();

        const api = initDataTable(element);

        expect(api).not.toBeNull();
        expect(received).toHaveLength(1);
        expect(received[0]).toEqual(datatableDefaults());
        expect(element.classList.contains('dataTable')).toBe(true);
        expect(element.classList.contains('initialized')).toBe(true);
        expect(api?.rows().data()).toBeDefined();
    });

    it('usa o dicionário pt-BR na tela', () => {
        const element = table({ rows: 0 });

        initDataTable(element);

        expect(document.body.textContent).toContain('Pesquisar');
    });

    it('as opções do chamador sobrepõem os padrões', () => {
        const received = captureDataTableOptions();

        initDataTable(table(), { responsive: false, paging: false, columnDefs: [{ orderable: false, targets: [1] }] });

        expect(received[0]).toEqual({
            ...datatableDefaults(),
            responsive: false,
            paging: false,
            columnDefs: [{ orderable: false, targets: [1] }],
        });
    });

    it('pula a tabela que já é um DataTable (classe dataTable), como o init.js', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ className: 'js-tag-table dataTable' });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
    });

    it('pula a tabela já inicializada (classe initialized), como o init.js', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ className: 'js-tag-table initialized' });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
    });

    it('pula a tabela com a linha .empty do CGridView, sem tocar nela', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table({ empty: true });

        expect(initDataTable(element)).toBeNull();
        expect(spy).not.toHaveBeenCalled();
        expect(element.classList.contains('initialized')).toBe(false);
    });

    it('chamar duas vezes na mesma tabela não duplica o plugin', () => {
        const spy = vi.spyOn($.fn, 'DataTable');
        const element = table();

        expect(initDataTable(element)).not.toBeNull();
        expect(initDataTable(element)).toBeNull();

        expect(spy).toHaveBeenCalledTimes(1);
    });

    it('avisa com uma mensagem clara quando o DataTables não está na página', () => {
        const saved = $.fn.DataTable;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.DataTable;
        try {
            expect(() => initDataTable(table())).toThrow(/DataTables não está na página/);
        } finally {
            $.fn.DataTable = saved;
        }
    });
});

describe('components/datatable.js: clearPipeline()', () => {
    it('registerClearPipeline acrescenta clearPipeline() à API e ele liga clearCache', () => {
        registerClearPipeline();
        registerClearPipeline(); // repetir não faz mal
        const api = /** @type {DataTablesApi} */ (initDataTable(table()));

        expect(typeof api.clearPipeline).toBe('function');
        const settings = /** @type {Array<DataTablesSettings>} */ (/** @type {any} */ (api).settings());
        expect(settings[0].clearCache).toBeUndefined();

        const result = /** @type {() => DataTablesApi} */ (api.clearPipeline)();

        expect(settings[0].clearCache).toBe(true);
        expect(result).toBeDefined();
    });

    it('initDataTable registra o clearPipeline sozinho', () => {
        const api = /** @type {DataTablesApi} */ (initDataTable(table()));

        expect(typeof api.clearPipeline).toBe('function');
    });

    it('avisa com uma mensagem clara quando o DataTables não está na página', () => {
        const saved = $.fn.dataTable;
        // @ts-expect-error simula a página sem o plugin
        delete $.fn.dataTable;
        try {
            expect(() => registerClearPipeline()).toThrow(/DataTables não está na página/);
        } finally {
            $.fn.dataTable = saved;
        }
    });
});

/**
 * Um servidor falso: responde `request.length` linhas a partir de `request.start`, e anota o que recebeu.
 *
 * @returns {{ ajax: ReturnType<typeof vi.spyOn>, requests: Array<Record<string, unknown>>, options: Array<Record<string, unknown>> }}
 */
function fakeServer() {
    /** @type {Array<Record<string, unknown>>} */
    const requests = [];
    /** @type {Array<Record<string, unknown>>} */
    const options = [];
    const ajax = vi.spyOn($, 'ajax').mockImplementation((/** @type {any} */ settings) => {
        options.push({ ...settings, data: undefined });
        requests.push(JSON.parse(JSON.stringify(settings.data)));
        settings.beforeSend();
        const data = Array.from({ length: settings.data.length }, (_, i) => [settings.data.start + i]);
        settings.success({ draw: settings.data.draw, recordsTotal: 500, recordsFiltered: 500, data });

        return /** @type {any} */ ({});
    });

    return { ajax, requests, options };
}

/**
 * @param {Partial<DataTablesRequest>} [overrides]
 * @returns {DataTablesRequest}
 */
function request(overrides = {}) {
    return {
        draw: 1,
        start: 0,
        length: 10,
        order: [{ column: 0, dir: 'asc' }],
        columns: [{ data: 0 }, { data: 1 }],
        search: { value: '' },
        ...overrides,
    };
}

describe('components/datatable.js: pipeline', () => {
    it('pede cinco páginas de uma vez e entrega só a pedida', () => {
        const { requests, options } = fakeServer();
        const draw = vi.fn();
        const fn = pipeline({ url: '/servidor', method: 'POST' });

        fn(request(), draw, {});

        expect(requests).toHaveLength(1);
        expect(requests[0]).toMatchObject({ start: 0, length: 50 });
        expect(options[0]).toMatchObject({ type: 'POST', url: '/servidor', dataType: 'json', cache: false });
        const json = /** @type {{ data: unknown[] }} */ (draw.mock.calls[0][0]);
        expect(json.data).toHaveLength(10);
        expect(json.data[0]).toEqual([0]);
    });

    it('responde as páginas seguintes do cache, sem ir ao servidor, e atualiza o draw', () => {
        const { requests } = fakeServer();
        const draw = vi.fn();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), draw, {});
        fn(request({ start: 10, draw: 2 }), draw, {});

        expect(requests).toHaveLength(1);
        const second = /** @type {{ data: unknown[], draw: number }} */ (draw.mock.calls[1][0]);
        expect(second.draw).toBe(2);
        expect(second.data).toHaveLength(10);
        expect(second.data[0]).toEqual([10]);
    });

    it('volta ao servidor quando o pedido sai do cache', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), vi.fn(), {});
        fn(request({ start: 50, draw: 2 }), vi.fn(), {});

        expect(requests).toHaveLength(2);
        expect(requests[1]).toMatchObject({ start: 50, length: 50 });
    });

    it('volta ao servidor quando a ordenação, as colunas ou a busca mudam', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request(), vi.fn(), {});
        fn(request({ start: 10, order: [{ column: 1, dir: 'desc' }] }), vi.fn(), {});
        fn(request({ start: 10, order: [{ column: 1, dir: 'desc' }], search: { value: 'ana' } }), vi.fn(), {});
        fn(
            request({
                start: 10,
                order: [{ column: 1, dir: 'desc' }],
                search: { value: 'ana' },
                columns: [{ data: 0 }],
            }),
            vi.fn(),
            {},
        );

        expect(requests).toHaveLength(4);
    });

    it('clearCache (o clearPipeline) força um pedido e se desliga sozinho', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });
        const settings = /** @type {DataTablesSettings} */ ({});

        fn(request(), vi.fn(), settings);
        settings.clearCache = true;
        fn(request({ start: 10 }), vi.fn(), settings);
        fn(request({ start: 20 }), vi.fn(), settings);

        expect(requests).toHaveLength(2);
        expect(settings.clearCache).toBe(false);
    });

    it('ao voltar para antes do cache, recua as páginas já guardadas', () => {
        const { requests } = fakeServer();
        const fn = pipeline({ url: '/servidor' });

        fn(request({ start: 100 }), vi.fn(), {});
        fn(request({ start: 50 }), vi.fn(), {});

        expect(requests[1]).toMatchObject({ start: 10, length: 50 });
    });

    it('data como função soma o que ela devolve; como objeto, estende o pedido', () => {
        const { requests } = fakeServer();

        pipeline({ url: '/servidor', data: (d) => ({ page: d.start / d.length + 1, perPage: d.length }) })(
            request(),
            vi.fn(),
            {},
        );
        pipeline({ url: '/servidor', data: { turma: 7 } })(request(), vi.fn(), {});

        expect(requests[0]).toMatchObject({ page: 1, perPage: 50 });
        expect(requests[1]).toMatchObject({ turma: 7 });
    });

    it('mostra e esconde o indicador de carregamento', () => {
        document.body.innerHTML = '<span class="loading-datatable-search" style="display:none"></span>';
        /** @type {string[]} */
        const states = [];
        const ajax = vi.spyOn($, 'ajax').mockImplementation((/** @type {any} */ settings) => {
            settings.beforeSend();
            states.push(/** @type {HTMLElement} */ (document.querySelector('.loading-datatable-search')).style.display);
            settings.success({ draw: 1, data: [] });
            states.push(/** @type {HTMLElement} */ (document.querySelector('.loading-datatable-search')).style.display);

            return /** @type {any} */ ({});
        });

        pipeline({ url: '/servidor' })(request(), vi.fn(), {});

        expect(ajax).toHaveBeenCalledTimes(1);
        expect(states[0]).not.toBe('none');
        expect(states[1]).toBe('none');
    });

    it('não escreve URL nenhuma: a URL vem sempre do chamador', () => {
        // O texto dos padrões é montado em partes para este arquivo também passar no grep do card (que olha todo
        // `frontend/components`, testes inclusos).
        expect(datatableSource).not.toMatch(new RegExp(`\\?${'r'}=`));
        expect(datatableSource).not.toContain(`get${'Script'}`);
        expect(datatableSource).not.toMatch(/window\.[A-Za-z]+\s*=[^=]/);
    });
});

describe('components/datatable.js: pipeline contra o js/datatables/init.js real', () => {
    /**
     * As mesmas sequências de pedidos passam pelo `pipeline` do legado e pelo novo, cada um com um servidor falso
     * igual; o que vai ao servidor e o que chega ao desenho precisa ser idêntico.
     */
    const SEQUENCES = {
        'paginação sequencial': [
            {},
            { start: 10 },
            { start: 20 },
            { start: 30 },
            { start: 40 },
            { start: 50 },
            { start: 60 },
        ],
        'volta para trás': [{ start: 100 }, { start: 90 }, { start: 50 }, { start: 0 }, { start: 10 }],
        'muda a ordenação e a busca no meio': [
            {},
            { start: 10, order: [{ column: 1, dir: 'desc' }] },
            { start: 20, order: [{ column: 1, dir: 'desc' }] },
            { start: 20, order: [{ column: 1, dir: 'desc' }], search: { value: 'maria' } },
            { start: 30, order: [{ column: 1, dir: 'desc' }], search: { value: 'maria' } },
        ],
        'tamanhos de página diferentes': [
            { length: 25 },
            { start: 25, length: 25 },
            { start: 0, length: 100 },
            { length: -1 },
        ],
    };

    /**
     * @param {(opts: Record<string, unknown>) => DataTablesAjaxFunction} build
     * @param {Array<Partial<DataTablesRequest> & { clearCache?: boolean }>} sequence um passo com `clearCache: true`
     *   liga o `settings.clearCache` do DataTables antes do pedido (é o que o `clearPipeline()` faz)
     * @param {Record<string, unknown>} conf
     * @returns {{ requests: unknown[], options: unknown[], drawn: unknown[] }}
     */
    function run(build, sequence, conf) {
        const { requests, options } = fakeServer();
        const fn = build(conf);
        /** @type {unknown[]} */
        const drawn = [];
        const settings = /** @type {DataTablesSettings} */ ({});
        sequence.forEach(({ clearCache, ...overrides }, index) => {
            if (clearCache === true) {
                settings.clearCache = true;
            }
            fn(
                request({ draw: index + 1, ...overrides }),
                (json) => drawn.push(JSON.parse(JSON.stringify(json))),
                settings,
            );
        });
        vi.restoreAllMocks();

        return { requests, options, drawn };
    }

    /** @returns {(opts: Record<string, unknown>) => DataTablesAjaxFunction} */
    function legacyPipeline() {
        // O legado só define o `pipeline` dentro de `initDatatable`, que roda em `$(initDatatable)` (aqui, na hora, com o
        // DOM pronto). Sem tabelas na página ele não vai além disso.
        window.eval(legacyInitSource);

        return /** @type {any} */ ($.fn.dataTable).pipeline;
    }

    it.each(Object.entries(SEQUENCES))(
        '%s: mesmas idas ao servidor e mesmas respostas do legado',
        (_name, sequence) => {
            const conf = { url: '/servidor', method: 'POST', pages: 5 };

            const legacy = run(legacyPipeline(), sequence, conf);
            const current = run(
                (opts) => pipeline(/** @type {import('./datatable.js').PipelineOptions} */ (opts)),
                sequence,
                conf,
            );

            expect(current.requests).toEqual(legacy.requests);
            expect(current.drawn).toEqual(legacy.drawn);
            expect(current.requests.length).toBeGreaterThan(0);
        },
    );

    /**
     * @param {Record<string, unknown>} conf
     * @param {Array<Partial<DataTablesRequest> & { clearCache?: boolean }>} sequence
     */
    function expectSameAsLegacy(conf, sequence) {
        const legacy = run(legacyPipeline(), sequence, conf);
        const current = run(
            (opts) => pipeline(/** @type {import('./datatable.js').PipelineOptions} */ (opts)),
            sequence,
            conf,
        );

        expect(current.requests).toEqual(legacy.requests);
        // As opções do $.ajax (url, tipo, dataType...) iguais; os callbacks são funções de cada implementação.
        const shape = (/** @type {unknown[]} */ list) =>
            list.map((item) =>
                Object.fromEntries(
                    Object.entries(/** @type {Record<string, unknown>} */ (item)).map(([key, value]) => [
                        key,
                        typeof value === 'function' ? 'function' : value,
                    ]),
                ),
            );
        expect(shape(current.options)).toEqual(shape(legacy.options));
        expect(current.drawn).toEqual(legacy.drawn);
        expect(current.requests.length).toBeGreaterThan(0);
    }

    it('o pipeline do legado exportado e o novo concordam também com cache menor (pages: 2)', () => {
        expectSameAsLegacy({ url: '/servidor', pages: 2 }, SEQUENCES['paginação sequencial']);
    });

    it('clearCache (clearPipeline) no meio da paginação: mesmas idas ao servidor que o legado', () => {
        expectSameAsLegacy({ url: '/servidor', pages: 5 }, [
            {},
            { start: 10 },
            { start: 20, clearCache: true },
            { start: 30 },
        ]);
    });

    it('`data` do chamador como função e como objeto: o mesmo pedido que o legado', () => {
        const sequence = [{}, { start: 10 }, { start: 60 }];

        expectSameAsLegacy(
            {
                url: '/servidor',
                pages: 5,
                data: (/** @type {any} */ d) => ({ page: d.start / d.length + 1, turma: 7 }),
            },
            sequence,
        );
        expectSameAsLegacy({ url: '/servidor', pages: 5, data: { turma: 7 } }, sequence);
    });

    it('as opções do ajax (url, método) chegam iguais ao $.ajax: GET por padrão e POST quando pedido', () => {
        expectSameAsLegacy({ url: '/servidor' }, [{}, { start: 10 }]);
        expectSameAsLegacy({ url: '/servidor', method: 'POST', pages: 3 }, [{}, { start: 40 }]);
    });
});
