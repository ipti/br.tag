/// <reference types="jquery" />

// Tipos dos plugins do jQuery que o TAG usa e que não vêm no @types/jquery. É um arquivo de declaração global:
// quem escreve `$(el).select2(...)` em frontend/ passa a ter o método tipado, e um erro de digitação falha o `typecheck`.
//
// As versões em uso (plano, seção 7): select2 3.4.5 (API por string, não a 4.x), jquery.mask, bootstrap-datepicker
// 1.6, DataTables (o `themes/default/js/datatables.min.js` é a 1.13.2, não a 1.10 que o plano cita) e os plugins de
// modal, tooltip e collapse do Bootstrap 2. Os tipos descrevem só o que o código do TAG chama; acrescente
// aqui quando uma página nova precisar de mais.

/**
 * Opções do select2 que o TAG usa. As de seleção máxima têm o nome da 3.x (`maximumSelectionSize`) e o da 4.x
 * (`maximumSelectionLength`); `frontend/components/select2.js` escolhe o certo pela versão do plugin.
 */
interface Select2Options {
    placeholder?: string;
    allowClear?: boolean;
    width?: string;
    minimumInputLength?: number;
    minimumResultsForSearch?: number;
    maximumSelectionSize?: number;
    maximumSelectionLength?: number;
    dropdownCssClass?: string;
    multiple?: boolean;
    data?: Array<{ id: string | number; text: string }>;
    formatNoMatches?: (term: string) => string;
    /** Busca no servidor (3.x): `url` + `data(term)` montam o pedido e `results(resposta)` devolve `{ results }`. */
    ajax?: Select2AjaxOptions;
    /** Texto do item escolhido. O select2 3 o passa por `escapeMarkup` antes de mostrar. */
    formatSelection?: (item: Select2Item) => string;
    /** HTML de cada resultado da lista; só vale como HTML se `escapeMarkup` devolver o texto como veio. */
    formatResult?: (item: Select2Item) => string;
    escapeMarkup?: (markup: string) => string;
}

/** Um item do select2 vindo do servidor: `id` e `text` (ou os campos próprios do TAG, como `code` e `description`). */
interface Select2Item {
    id?: string | number;
    text?: string;
    [field: string]: unknown;
}

/** Opção `ajax` do select2 3.4. */
interface Select2AjaxOptions {
    url: string;
    dataType?: string;
    quietMillis?: number;
    cache?: boolean;
    data?: (term: string, page: number) => Record<string, unknown>;
    results?: (data: unknown, page: number) => { results: Select2Item[]; more?: boolean };
}

/** Máscara dinâmica do jquery.mask: recebe o valor digitado e devolve a máscara a aplicar. */
type MaskFunction = (value: string, event?: Event, field?: JQuery, options?: MaskOptions) => string;

/** Opções do jquery.mask. */
interface MaskOptions {
    reverse?: boolean;
    placeholder?: string;
    clearIfNotMatch?: boolean;
    selectOnFocus?: boolean;
    translation?: Record<string, { pattern: RegExp; optional?: boolean; recursive?: boolean } | null>;
    onChange?: (value: string) => void;
    onKeyPress?: (value: string, event: Event, field: JQuery, options: MaskOptions) => void;
}

/** Opções do bootstrap-datepicker (1.6.x, exposto como `$.fn.bsDatepicker`) que o TAG usa. */
interface BsDatepickerOptions {
    language?: string;
    format?: string;
    autoclose?: boolean;
    todayHighlight?: boolean;
    allowInputToggle?: boolean;
    disableTouchKeyboard?: boolean;
    keyboardNavigation?: boolean;
    orientation?: string;
    clearBtn?: boolean;
    maxViewMode?: number;
    startDate?: string | Date;
    endDate?: string | Date;
    container?: string | Element;
}

/** O que o DataTables manda ao servidor no modo `serverSide`. Só os campos que o TAG lê. */
interface DataTablesRequest {
    draw: number;
    start: number;
    length: number;
    order: unknown;
    columns: unknown;
    search: unknown;
    [key: string]: unknown;
}

/** Estado interno de uma tabela do DataTables. `clearCache` é o que o `clearPipeline()` liga. */
interface DataTablesSettings {
    clearCache?: boolean;
    [key: string]: unknown;
}

/** Opção `ajax` em forma de função (o `pipeline` devolve uma). */
type DataTablesAjaxFunction = (
    request: DataTablesRequest,
    drawCallback: (json: unknown) => void,
    settings: DataTablesSettings,
) => unknown;

/** Opções do DataTables (1.13 em uso, API compatível com a 1.10) que o TAG usa. */
interface DataTablesOptions {
    language?: Record<string, unknown>;
    paging?: boolean;
    searching?: boolean;
    ordering?: boolean;
    order?: Array<[number, 'asc' | 'desc']>;
    pageLength?: number;
    columnDefs?: Array<Record<string, unknown>>;
    destroy?: boolean;
    serverSide?: boolean;
    responsive?: boolean;
    select?: boolean | { items?: string; style?: string };
    ajax?: string | DataTablesAjaxFunction;
    orderCellsTop?: boolean;
}

/** API do DataTables devolvida por `.DataTable()` (maiúsculo). Só o que o TAG chama. */
interface DataTablesApi {
    draw(resetPaging?: boolean): DataTablesApi;
    destroy(remove?: boolean): void;
    clear(): DataTablesApi;
    search(value: string): DataTablesApi;
    rows(selector?: unknown): { data(): unknown; remove(): DataTablesApi };
    /** Existe depois de `registerClearPipeline()` (frontend/components/datatable.js). */
    clearPipeline?(): DataTablesApi;
}

/** `$.fn.dataTable`: o plugin (minúsculo, devolve o jQuery) e o que ele pendura em si. */
interface DataTablesFunction {
    (options?: DataTablesOptions): JQuery;
    version: string;
    Api: {
        register(
            name: string,
            handler: (this: { iterator(type: string, fn: (settings: DataTablesSettings) => void): unknown }) => unknown,
        ): void;
    };
}

/** Comandos do modal, do tooltip e do collapse do Bootstrap 2. */
type Bootstrap2Command = 'show' | 'hide' | 'toggle' | 'destroy';

/** Botão do diálogo do jQuery UI. */
interface JQueryUiDialogButton {
    text: string;
    click: () => void;
}

/** Opções do `.dialog()` do jQuery UI (vendor) que o TAG usa. */
interface JQueryUiDialogOptions {
    autoOpen?: boolean;
    height?: number | string;
    width?: number | string;
    modal?: boolean;
    draggable?: boolean;
    resizable?: boolean;
    buttons?: JQueryUiDialogButton[];
}

// O @types/jquery declara `interface JQuery<TElement = HTMLElement>`; é preciso repetir os parâmetros de tipo.
interface JQuery<TElement = HTMLElement> {
    /** jQuery UI Dialog (formulário da turma). O jQuery UI move o elemento para o fim do `<body>` ao criar o diálogo. */
    dialog(options?: JQueryUiDialogOptions): this;
    dialog(command: 'open' | 'close' | 'destroy'): this;

    select2(options?: Select2Options): this;
    select2(command: 'val'): string | string[];
    select2(command: 'val', value: string | number | Array<string | number> | null): this;
    select2(command: 'data'): unknown;
    select2(command: 'data', value: unknown): this;
    select2(command: 'open' | 'close' | 'destroy' | 'enable' | 'disable'): this;

    mask(mask: string | MaskFunction, options?: MaskOptions): this;
    unmask(): this;

    /** bootstrap-datepicker (o `$.fn.datepicker` do jQuery UI fica livre: R2-FRONT-05). */
    bsDatepicker(options?: BsDatepickerOptions): this;

    /** DataTables antigo (minúsculo): devolve o jQuery; também carrega `Api` e `version`. */
    dataTable: DataTablesFunction;
    /** DataTables novo (maiúsculo): devolve a API. */
    DataTable(options?: DataTablesOptions): DataTablesApi;

    modal(command?: Bootstrap2Command | { backdrop?: boolean | 'static'; keyboard?: boolean; show?: boolean }): this;
    tooltip(
        command?:
            | Bootstrap2Command
            | { container?: string | Element | false; placement?: string; title?: string; trigger?: string },
    ): this;
    collapse(command?: Bootstrap2Command | { toggle?: boolean; parent?: string }): this;

    /** jQuery UI Sortable (aba "Ordem diária"): ids dos itens na ordem atual e destruição do plugin. */
    sortable(command: 'toArray'): string[];
    sortable(command: 'destroy'): this;

    /** jQuery UI Accordion (usado no diário de classe). */
    accordion(command: 'destroy'): this;
    accordion(options?: {
        active?: boolean | number;
        collapsible?: boolean;
        icons?: boolean | null | Record<string, string>;
        heightStyle?: string;
        animate?: number | boolean | string;
    }): this;
}

// Globais que o PHP injeta (TUrlBridge), SDKs de observabilidade (Sentry/Raven) e a ponte legada (R3-FRONT-04).
interface SentryCaptureContext {
    tags?: Record<string, string | number | boolean | undefined>;
    extra?: Record<string, unknown>;
}

interface SentryLikeClient {
    captureMessage?(message: string, context?: SentryCaptureContext): unknown;
}

interface Window {
    /** Rotas geradas pelo TUrlBridge (substituem os `?r=` escritos à mão). */
    AppRoutes?: Record<string, string>;
    /** Namespace global da ponte legada. */
    TAG?: Record<string, unknown>;
    /** SDK moderno do Sentry (opcional). */
    Sentry?: SentryLikeClient;
    /** SDK legado Raven do componente yii-sentry (opcional). */
    Raven?: SentryLikeClient;
}

// Folhas de estilo que um módulo importa só pelo efeito (o Vite as põe no CSS da entrada, que o `registerEntry` carrega).
declare module 'quill/dist/quill.snow.css';
