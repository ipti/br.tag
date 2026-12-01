/// <reference types="jquery" />

// Tipos dos plugins do jQuery que o TAG usa e que não vêm no @types/jquery. É um arquivo de declaração global:
// quem escreve `$(el).select2(...)` em frontend/ passa a ter o método tipado, e um erro de digitação falha o `typecheck`.
//
// As versões em uso (plano, seção 7): select2 3.4.5 (API por string, não a 4.x), jquery.mask, DataTables 1.10 e os
// plugins de modal, tooltip e collapse do Bootstrap 2. Os tipos descrevem só o que o código do TAG chama; acrescente
// aqui quando uma página nova precisar de mais.

/** Opções do select2 3.x que o TAG usa. */
interface Select2Options {
    placeholder?: string;
    allowClear?: boolean;
    width?: string;
    minimumInputLength?: number;
    multiple?: boolean;
    data?: Array<{ id: string | number; text: string }>;
    formatNoMatches?: (term: string) => string;
}

/** Opções do jquery.mask. */
interface MaskOptions {
    reverse?: boolean;
    placeholder?: string;
    clearIfNotMatch?: boolean;
    selectOnFocus?: boolean;
    translation?: Record<string, { pattern: RegExp; optional?: boolean; recursive?: boolean } | null>;
    onChange?: (value: string) => void;
}

/** Opções do DataTables 1.10 que o TAG usa. */
interface DataTablesOptions {
    language?: Record<string, unknown>;
    paging?: boolean;
    searching?: boolean;
    ordering?: boolean;
    order?: Array<[number, 'asc' | 'desc']>;
    pageLength?: number;
    columnDefs?: Array<Record<string, unknown>>;
    destroy?: boolean;
}

/** API do DataTables devolvida por `.DataTable()` (maiúsculo). Só o que o TAG chama. */
interface DataTablesApi {
    draw(resetPaging?: boolean): DataTablesApi;
    destroy(remove?: boolean): void;
    clear(): DataTablesApi;
    search(value: string): DataTablesApi;
    rows(selector?: unknown): { data(): unknown; remove(): DataTablesApi };
}

/** Comandos do modal, do tooltip e do collapse do Bootstrap 2. */
type Bootstrap2Command = 'show' | 'hide' | 'toggle' | 'destroy';

// O @types/jquery declara `interface JQuery<TElement = HTMLElement>`; é preciso repetir os parâmetros de tipo.
interface JQuery<TElement = HTMLElement> {
    select2(options?: Select2Options): this;
    select2(command: 'val'): string | string[];
    select2(command: 'val', value: string | number | Array<string | number> | null): this;
    select2(command: 'data'): unknown;
    select2(command: 'open' | 'close' | 'destroy' | 'enable' | 'disable'): this;

    mask(mask: string, options?: MaskOptions): this;
    unmask(): this;

    /** DataTables antigo (minúsculo): devolve o jQuery. */
    dataTable(options?: DataTablesOptions): this;
    /** DataTables novo (maiúsculo): devolve a API. */
    DataTable(options?: DataTablesOptions): DataTablesApi;

    modal(command?: Bootstrap2Command | { backdrop?: boolean | 'static'; keyboard?: boolean; show?: boolean }): this;
    tooltip(command?: Bootstrap2Command | { placement?: string; title?: string; trigger?: string }): this;
    collapse(command?: Bootstrap2Command | { toggle?: boolean; parent?: string }): this;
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
